<?php

namespace App\Services\Shipping;

use App\Models\Settings;
use App\Services\Catalog\SettingsService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Leitura e escrita da configuração de frete (`settings.shipping`), incluindo
 * as credenciais por transportadora. Os campos sensíveis (`token`,
 * `webhookSecret`) são guardados **criptografados** no banco e nunca devolvidos
 * em texto para o cliente — a UI recebe apenas flags (`tokenSet`).
 */
class ShippingSettingsService
{
    /** Transportadoras com credenciais configuráveis. */
    public const CARRIERS = ['superfrete', 'melhorenvio'];

    /** Base URL por transportadora e ambiente. */
    private const BASE_URLS = [
        'superfrete' => [
            'sandbox' => 'https://sandbox.superfrete.com',
            'production' => 'https://api.superfrete.com',
        ],
        'melhorenvio' => [
            'sandbox' => 'https://sandbox.melhorenvio.com.br',
            'production' => 'https://www.melhorenvio.com.br',
        ],
    ];

    /**
     * Credenciais efetivas de uma transportadora: valores do banco
     * (descriptografados) com fallback para `config/services.*` (env).
     *
     * @return array{environment:string,token:?string,webhookSecret:?string}
     */
    public static function credentials(string $carrier): array
    {
        $stored = SettingsService::shipping()['carriers'][$carrier] ?? [];

        return [
            'environment' => $stored['environment'] ?? (string) config("services.{$carrier}.environment", 'sandbox'),
            'token' => static::decrypt($stored['token'] ?? null) ?? config("services.{$carrier}.token"),
            'webhookSecret' => static::decrypt($stored['webhookSecret'] ?? null) ?? config("services.{$carrier}.webhook_secret"),
        ];
    }

    /**
     * Injeta as credenciais efetivas em `config('services.<carrier>')`, para
     * que os clientes HTTP estáticos (SuperFreteService / MelhorEnvioService) as
     * usem. Opcionalmente aceita credenciais avulsas (ex.: teste de conexão).
     *
     * @param  array{environment?:string,token?:?string,webhookSecret?:?string}|null  $override
     */
    public static function applyToConfig(string $carrier, ?array $override = null): void
    {
        $creds = $override ? array_merge(static::credentials($carrier), $override) : static::credentials($carrier);
        $environment = $creds['environment'] ?? 'sandbox';

        config()->set("services.{$carrier}.token", $creds['token']);
        config()->set("services.{$carrier}.webhook_secret", $creds['webhookSecret']);
        config()->set("services.{$carrier}.base_url", static::baseUrl($carrier, $environment));

        if (empty(config("services.{$carrier}.user_agent"))) {
            config()->set("services.{$carrier}.user_agent", 'Guinnu Atacadao (allanranier18@gmail.com)');
        }
    }

    public static function baseUrl(string $carrier, string $environment): string
    {
        return self::BASE_URLS[$carrier][$environment]
            ?? self::BASE_URLS[$carrier]['sandbox']
            ?? (string) config("services.{$carrier}.base_url");
    }

    /**
     * Configuração completa para a UI admin, com secrets mascarados.
     *
     * @return array<string,mixed>
     */
    public static function maskedView(): array
    {
        $shipping = SettingsService::shipping();

        $carriers = [];
        foreach (self::CARRIERS as $carrier) {
            $creds = static::credentials($carrier);

            $carriers[$carrier] = [
                'environment' => $creds['environment'],
                'tokenSet' => ! empty($creds['token']),
                'webhookSecretSet' => ! empty($creds['webhookSecret']),
                'webhookUrl' => url("/api/v1/webhooks/shipping/{$carrier}"),
            ];
        }

        return [
            'carrier' => CarrierManager::activeName($shipping),
            'origin' => $shipping['origin'] ?? [],
            'handlingDays' => $shipping['handlingDays'] ?? 1,
            'methods' => $shipping['methods'] ?? [],
            'freeShipping' => $shipping['freeShipping'] ?? [],
            'carriers' => $carriers,
        ];
    }

    /**
     * Persiste a configuração. Campos de secret vazios preservam o valor atual;
     * valores novos são criptografados.
     *
     * @param  array<string,mixed>  $input
     */
    public static function save(array $input): Settings
    {
        $current = SettingsService::shipping();
        $storedCarriers = $current['carriers'] ?? [];

        $carriers = [];
        foreach (self::CARRIERS as $carrier) {
            $entry = $storedCarriers[$carrier] ?? [];
            $incoming = $input['carriers'][$carrier] ?? [];

            if (array_key_exists('environment', $incoming)) {
                $entry['environment'] = $incoming['environment'];
            }

            foreach (['token', 'webhookSecret'] as $field) {
                if (! empty($incoming[$field])) {
                    $entry[$field] = Crypt::encryptString($incoming[$field]);
                }
            }

            $carriers[$carrier] = $entry;
        }

        $shipping = array_merge($current, array_intersect_key($input, array_flip([
            'carrier', 'origin', 'handlingDays', 'methods', 'freeShipping',
        ])));
        $shipping['carriers'] = $carriers;

        $settings = Settings::firstOrCreate(['id' => 'main']);
        $settings->shipping = $shipping;
        $settings->save();

        SettingsService::flush();

        return $settings;
    }

    private static function decrypt(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            // Valor não criptografado (legado) ou corrompido: ignora.
            return null;
        }
    }
}

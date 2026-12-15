<?php

namespace App\Services\Payment;

use App\Models\Settings;
use App\Services\Catalog\SettingsService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Leitura e escrita da configuração de pagamento (`settings.payments`),
 * incluindo as credenciais do Mercado Pago. Os campos sensíveis
 * (`accessToken`, `webhookSecret`) são guardados **criptografados** no banco e
 * nunca devolvidos em texto para o cliente — a UI recebe apenas flags
 * (`accessTokenSet`). A `publicKey` é retornada em claro (é pública por design,
 * usada pelo MP.js no frontend para tokenizar o cartão).
 */
class PaymentSettingsService
{
    /**
     * Credenciais efetivas do Mercado Pago: valores do banco (descriptografados)
     * com fallback para `config/services.mercadopago` (env).
     *
     * @return array{environment:string,accessToken:?string,publicKey:?string,webhookSecret:?string}
     */
    public static function credentials(): array
    {
        $stored = SettingsService::payments()['gateway'] ?? [];

        return [
            'environment' => $stored['environment'] ?? (string) config('services.mercadopago.environment', 'sandbox'),
            'accessToken' => static::decrypt($stored['accessToken'] ?? null) ?? config('services.mercadopago.access_token'),
            'publicKey' => ($stored['publicKey'] ?? null) ?: config('services.mercadopago.public_key'),
            'webhookSecret' => static::decrypt($stored['webhookSecret'] ?? null) ?? config('services.mercadopago.webhook_secret'),
        ];
    }

    /**
     * Injeta as credenciais efetivas em `config('services.mercadopago')`, para
     * que {@see MercadoPagoService} as use. Opcionalmente aceita credenciais
     * avulsas (ex.: teste de conexão no admin).
     *
     * @param  array{environment?:string,accessToken?:?string,publicKey?:?string,webhookSecret?:?string}|null  $override
     */
    public static function applyToConfig(?array $override = null): void
    {
        $creds = $override ? array_merge(static::credentials(), array_filter($override, fn ($v) => $v !== null)) : static::credentials();

        config()->set('services.mercadopago.access_token', $creds['accessToken']);
        config()->set('services.mercadopago.public_key', $creds['publicKey']);
        config()->set('services.mercadopago.webhook_secret', $creds['webhookSecret']);
        config()->set('services.mercadopago.environment', $creds['environment']);
    }

    /**
     * Configuração completa para a UI admin, com secrets mascarados.
     *
     * @return array<string,mixed>
     */
    public static function maskedView(): array
    {
        $payments = SettingsService::payments();
        $creds = static::credentials();

        return [
            'enabledMethods' => $payments['enabledMethods'] ?? [],
            'pixDiscountPercent' => $payments['pixDiscountPercent'] ?? 0,
            'pixExpirationMinutes' => $payments['pixExpirationMinutes'] ?? 30,
            'cardReservationMinutes' => $payments['cardReservationMinutes'] ?? 15,
            'maxInstallments' => $payments['maxInstallments'] ?? 1,
            'interestFreeInstallments' => $payments['interestFreeInstallments'] ?? 1,
            'monthlyInterestPercent' => $payments['monthlyInterestPercent'] ?? 0,
            'minInstallmentCents' => $payments['minInstallmentCents'] ?? 0,
            'gateway' => [
                'provider' => 'mercadopago',
                'environment' => $creds['environment'],
                'publicKey' => $creds['publicKey'],
                'accessTokenSet' => ! empty($creds['accessToken']),
                'webhookSecretSet' => ! empty($creds['webhookSecret']),
                'webhookUrl' => url('/api/v1/webhooks/mercadopago'),
            ],
        ];
    }

    /**
     * Persiste a configuração de pagamento. Os secrets (`accessToken`,
     * `webhookSecret`) vazios preservam o valor atual; valores novos são
     * criptografados. A `publicKey` é guardada em claro.
     *
     * @param  array<string,mixed>  $input
     */
    public static function save(array $input): Settings
    {
        $current = SettingsService::payments();
        $gateway = $current['gateway'] ?? [];
        $incoming = $input['gateway'] ?? [];

        if (array_key_exists('environment', $incoming)) {
            $gateway['environment'] = $incoming['environment'];
        }

        if (array_key_exists('publicKey', $incoming)) {
            $gateway['publicKey'] = $incoming['publicKey'] ?: null;
        }

        foreach (['accessToken', 'webhookSecret'] as $field) {
            if (! empty($incoming[$field])) {
                $gateway[$field] = Crypt::encryptString($incoming[$field]);
            }
        }

        $payments = array_merge($current, array_intersect_key($input, array_flip([
            'enabledMethods', 'pixDiscountPercent', 'pixExpirationMinutes', 'cardReservationMinutes',
            'maxInstallments', 'interestFreeInstallments', 'monthlyInterestPercent', 'minInstallmentCents',
        ])));
        $payments['gateway'] = $gateway;

        $settings = Settings::firstOrCreate(['id' => 'main']);
        $settings->payments = $payments;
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

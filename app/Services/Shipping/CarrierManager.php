<?php

namespace App\Services\Shipping;

use App\Services\Catalog\SettingsService;
use App\Services\Shipping\Carriers\MelhorEnvioCarrier;
use App\Services\Shipping\Carriers\SuperFreteCarrier;
use App\Services\Shipping\Contracts\ShippingCarrier;

/**
 * Resolve a transportadora ativa a partir de `settings.shipping` e injeta as
 * credenciais no config antes de devolver o driver. É o único ponto que
 * {@see ShippingService} e {@see ShipmentService} usam para falar com uma
 * transportadora.
 */
class CarrierManager
{
    /**
     * Transportadora ativa, com credenciais já aplicadas. Retorna `null` quando
     * o modo é demo ou não há token configurado (cotação cai na tabela interna).
     *
     * @param  array<string,mixed>|null  $shipping
     */
    public static function active(?array $shipping = null): ?ShippingCarrier
    {
        $shipping ??= SettingsService::shipping();
        $key = static::resolveKey($shipping);

        if ($key === null) {
            return null;
        }

        ShippingSettingsService::applyToConfig($key);

        if (empty(config("services.{$key}.token"))) {
            return null;
        }

        return static::make($key);
    }

    /**
     * Driver específico com credenciais aplicadas (webhook, reimpressão, teste).
     *
     * @param  array{environment?:string,token?:?string,webhookSecret?:?string}|null  $override
     */
    public static function driver(string $key, ?array $override = null): ShippingCarrier
    {
        ShippingSettingsService::applyToConfig($key, $override);

        return static::make($key);
    }

    /**
     * Chave da transportadora ativa, ou `null` para demo.
     *
     * @param  array<string,mixed>  $shipping
     */
    public static function resolveKey(array $shipping): ?string
    {
        $carrier = $shipping['carrier'] ?? null;

        if ($carrier === 'demo') {
            return null;
        }

        if (in_array($carrier, ShippingSettingsService::CARRIERS, true)) {
            return $carrier;
        }

        // Compatibilidade com o campo legado `provider` ('demo' | 'auto').
        if (($shipping['provider'] ?? 'auto') === 'demo') {
            return null;
        }

        return 'superfrete';
    }

    /**
     * Nome da transportadora ativa para exibição ('superfrete'|'melhorenvio'|'demo').
     *
     * @param  array<string,mixed>  $shipping
     */
    public static function activeName(array $shipping): string
    {
        return static::resolveKey($shipping) ?? 'demo';
    }

    /**
     * Chave da transportadora a partir do rótulo gravado em `shipments.carrier`
     * (ex.: 'Melhor Envio' → 'melhorenvio'). Usado na reimpressão/cancelamento.
     */
    public static function keyForLabel(?string $label): string
    {
        return match ($label) {
            'Melhor Envio' => 'melhorenvio',
            default => 'superfrete',
        };
    }

    private static function make(string $key): ShippingCarrier
    {
        return match ($key) {
            'melhorenvio' => new MelhorEnvioCarrier,
            default => new SuperFreteCarrier,
        };
    }
}

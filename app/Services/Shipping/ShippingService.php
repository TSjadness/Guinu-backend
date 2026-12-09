<?php

namespace App\Services\Shipping;

use App\Models\ProductVariant;
use App\Services\Catalog\SettingsService;
use App\Services\ZipCode\ZipCodeService;
use DomainException;
use Illuminate\Support\Facades\Log;
use Throwable;

class ShippingService
{
    /** Mapeia o código interno de método → código de serviço da SuperFrete. */
    private const SUPERFRETE_SERVICE_IDS = [
        'pac' => 1,
        'sedex' => 2,
    ];

    /** Mapeia o id de serviço retornado pela SuperFrete → código interno. */
    private const SUPERFRETE_METHOD_BY_ID = [
        1 => 'pac',
        2 => 'sedex',
    ];

    /** Caixa padrão (cm/kg) usada quando não há dimensões de produto disponíveis. */
    private const DEFAULT_PACKAGE = [
        'weight' => 0.3,
        'height' => 4,
        'width' => 12,
        'length' => 17,
    ];

    // PAC base price table (cents) by state — usado no modo demo e como fallback.
    private static array $PAC_TABLE = [
        'SP' => 1890,
        'RJ' => 2190, 'MG' => 2190, 'ES' => 2190,
        'PR' => 2490, 'SC' => 2490, 'RS' => 2490,
        'GO' => 2790, 'DF' => 2790, 'MT' => 2790, 'MS' => 2790,
        'BA' => 2990, 'SE' => 2990, 'AL' => 2990, 'PE' => 2990, 'PB' => 2990,
        'RN' => 2990, 'CE' => 2990, 'PI' => 2990, 'MA' => 2990,
        'PA' => 3390, 'AP' => 3390, 'AM' => 3390, 'RO' => 3390,
        'RR' => 3390, 'AC' => 3390, 'TO' => 3390,
    ];

    private static array $PAC_DEADLINE = [
        'SP' => 4,
        'RJ' => 5, 'MG' => 5, 'ES' => 5,
        'PR' => 6, 'SC' => 6, 'RS' => 7,
        'GO' => 7, 'DF' => 7, 'MT' => 8, 'MS' => 7,
        'BA' => 8, 'SE' => 8, 'AL' => 9, 'PE' => 8, 'PB' => 9,
        'RN' => 9, 'CE' => 8, 'PI' => 10, 'MA' => 10,
        'PA' => 12, 'AP' => 14, 'AM' => 14, 'RO' => 12,
        'RR' => 15, 'AC' => 15, 'TO' => 10,
    ];

    /**
     * Quote shipping for a given zip code and subtotal.
     *
     * @param  array{variantId:string,qty:int}[]  $lines
     * @return array{destination:array,options:array,missingForFreeCents:int|null}
     *
     * @throws DomainException with code NOT_FOUND
     */
    public static function quote(string $zip, array $lines = [], int $subtotalCents = 0): array
    {
        $destination = ZipCodeService::lookup($zip);
        $state = $destination['state'];

        $shippingSettings = SettingsService::shipping();
        $handlingDays = (int) ($shippingSettings['handlingDays'] ?? 1);
        $methods = array_values(array_filter(
            $shippingSettings['methods'] ?? [],
            fn ($method) => $method['enabled'] ?? true,
        ));

        $options = static::useSuperFrete($shippingSettings)
            ? static::superFreteOptions($destination, $lines, $methods, $handlingDays, $shippingSettings)
            : static::demoOptions($state, $methods, $handlingDays);

        [$options, $missingForFree] = static::applyFreeShipping($options, $state, $subtotalCents, $shippingSettings);

        usort($options, fn ($a, $b) => $a['priceCents'] <=> $b['priceCents'] ?: $a['deadlineDays'] <=> $b['deadlineDays']);

        return [
            'destination' => $destination,
            'options' => $options,
            'missingForFreeCents' => $missingForFree,
        ];
    }

    private static function useSuperFrete(array $shippingSettings): bool
    {
        $provider = $shippingSettings['provider'] ?? 'auto';

        if ($provider === 'demo') {
            return false;
        }

        return ! empty(config('services.superfrete.token'));
    }

    /**
     * Cota via API SuperFrete. Faz fallback para o modo demo em caso de falha.
     *
     * @param  array<int,array<string,mixed>>  $methods
     * @return array<int,array<string,mixed>>
     */
    private static function superFreteOptions(
        array $destination,
        array $lines,
        array $methods,
        int $handlingDays,
        array $shippingSettings,
    ): array {
        $services = collect($methods)
            ->map(fn ($method) => self::SUPERFRETE_SERVICE_IDS[$method['method']] ?? null)
            ->filter()
            ->unique()
            ->implode(',');

        if ($services === '') {
            return static::demoOptions($destination['state'], $methods, $handlingDays);
        }

        $origin = $shippingSettings['origin'] ?? [];
        $labels = collect($methods)->keyBy('method');

        try {
            $quotes = SuperFreteService::calculate(
                fromZip: $origin['zipCode'] ?? '01153000',
                toZip: $destination['zipCode'],
                package: static::buildPackage($lines),
                services: $services,
            );
        } catch (Throwable $e) {
            Log::warning('SuperFrete quote falhou, usando tabela demo.', ['error' => $e->getMessage()]);

            return static::demoOptions($destination['state'], $methods, $handlingDays);
        }

        $options = [];

        foreach ($quotes as $quote) {
            if (($quote['has_error'] ?? false) === true) {
                continue;
            }

            $method = self::SUPERFRETE_METHOD_BY_ID[$quote['id'] ?? 0] ?? null;
            if ($method === null) {
                continue;
            }

            $deadline = (int) ($quote['delivery_time'] ?? 0) + $handlingDays;

            $options[] = [
                'method' => $method,
                'label' => $labels[$method]['label'] ?? strtoupper($method),
                'priceCents' => (int) round(((float) ($quote['price'] ?? 0)) * 100),
                'deadlineDays' => $deadline,
                'free' => false,
                'carrier' => $quote['company']['name'] ?? 'Correios',
            ];
        }

        return $options !== [] ? $options : static::demoOptions($destination['state'], $methods, $handlingDays);
    }

    /**
     * Opções calculadas pela tabela interna (modo demo / fallback).
     *
     * @param  array<int,array<string,mixed>>  $methods
     * @return array<int,array<string,mixed>>
     */
    private static function demoOptions(string $state, array $methods, int $handlingDays): array
    {
        $pacBase = static::$PAC_TABLE[$state] ?? 3990;
        $pacDeadline = static::$PAC_DEADLINE[$state] ?? 15;

        $options = [];

        foreach ($methods as $method) {
            $priceFactor = (float) ($method['priceFactor'] ?? 1.0);
            $extraDays = (int) ($method['extraDays'] ?? 0);

            $options[] = [
                'method' => $method['method'],
                'label' => $method['label'] ?? strtoupper($method['method']),
                'priceCents' => (int) round($pacBase * $priceFactor),
                'deadlineDays' => $pacDeadline + $extraDays + $handlingDays,
                'free' => false,
                'carrier' => 'Correios',
            ];
        }

        return $options;
    }

    /**
     * Aplica regra de frete grátis às opções e calcula o quanto falta para atingi-la.
     *
     * @param  array<int,array<string,mixed>>  $options
     * @return array{0:array<int,array<string,mixed>>,1:int|null}
     */
    private static function applyFreeShipping(
        array $options,
        string $state,
        int $subtotalCents,
        array $shippingSettings,
    ): array {
        $freeShipping = $shippingSettings['freeShipping'] ?? [];
        $enabled = $freeShipping['enabled'] ?? false;
        $freeMin = (int) ($freeShipping['minSubtotalCents'] ?? 39900);
        $freeMethod = $freeShipping['method'] ?? 'pac';
        $freeStates = $freeShipping['states'] ?? [];
        $stateAllowed = empty($freeStates) || in_array($state, $freeStates);

        $hasFreeShipping = $enabled && $stateAllowed && $subtotalCents >= $freeMin;
        $missingForFree = $enabled && $stateAllowed && $subtotalCents < $freeMin
            ? $freeMin - $subtotalCents
            : null;

        foreach ($options as &$option) {
            if ($hasFreeShipping && $option['method'] === $freeMethod) {
                $option['free'] = true;
                $option['priceCents'] = 0;
            }
        }
        unset($option);

        return [$options, $missingForFree];
    }

    /**
     * Monta um pacote único (soma de peso, maior dimensão) a partir das linhas do carrinho.
     *
     * @param  array{variantId:string,qty:int}[]  $lines
     * @return array{weight:float,height:float,width:float,length:float}
     */
    private static function buildPackage(array $lines): array
    {
        if ($lines === []) {
            return self::DEFAULT_PACKAGE;
        }

        $variantIds = collect($lines)->pluck('variantId')->filter()->all();

        $products = ProductVariant::with('product:id,weight_grams,length_cm,width_cm,height_cm')
            ->whereIn('id', $variantIds)
            ->get()
            ->keyBy('id');

        $weight = 0.0;
        $height = 0.0;
        $width = (float) self::DEFAULT_PACKAGE['width'];
        $length = (float) self::DEFAULT_PACKAGE['length'];

        foreach ($lines as $line) {
            $qty = max(1, (int) ($line['qty'] ?? 1));
            $product = $products[$line['variantId'] ?? null]?->product;

            $weight += (($product?->weight_grams ?? 300) / 1000) * $qty;
            $height += (float) ($product?->height_cm ?? self::DEFAULT_PACKAGE['height']) * $qty;
            $width = max($width, (float) ($product?->width_cm ?? 0));
            $length = max($length, (float) ($product?->length_cm ?? 0));
        }

        return [
            'weight' => round(max($weight, 0.3), 3),
            'height' => max($height, 1),
            'width' => $width,
            'length' => $length,
        ];
    }
}

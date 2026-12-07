<?php

namespace App\Services\Shipping;

use App\Services\Catalog\SettingsService;
use App\Services\ZipCode\ZipCodeService;
use DomainException;

class ShippingService
{
    // PAC base price table (cents) by state
    // Simplified: region-based pricing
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
        $methods = $shippingSettings['methods'] ?? [];
        $freeShipping = $shippingSettings['freeShipping'] ?? [];

        $pacBase = static::$PAC_TABLE[$state] ?? 3990;
        $pacDeadline = static::$PAC_DEADLINE[$state] ?? 15;

        $freeShippingEnabled = ($freeShipping['enabled'] ?? false);
        $freeMin = (int) ($freeShipping['minSubtotalCents'] ?? 39900);
        $freeMethod = $freeShipping['method'] ?? 'pac';
        $freeStates = $freeShipping['states'] ?? [];
        $stateAllowed = empty($freeStates) || in_array($state, $freeStates);
        $hasFreeShipping = $freeShippingEnabled && $stateAllowed && $subtotalCents >= $freeMin;
        $missingForFree = $freeShippingEnabled && $stateAllowed && $subtotalCents < $freeMin
            ? $freeMin - $subtotalCents
            : null;

        $options = [];

        foreach ($methods as $method) {
            if (! ($method['enabled'] ?? true)) {
                continue;
            }

            $priceFactor = (float) ($method['priceFactor'] ?? 1.0);
            $extraDays = (int) ($method['extraDays'] ?? 0);
            $methodCode = $method['method'];

            $price = (int) round($pacBase * $priceFactor);
            $deadline = $pacDeadline + $extraDays + $handlingDays;

            $isFree = $hasFreeShipping && $methodCode === $freeMethod;

            $options[] = [
                'method' => $methodCode,
                'label' => $method['label'] ?? strtoupper($methodCode),
                'priceCents' => $isFree ? 0 : $price,
                'deadlineDays' => $deadline,
                'free' => $isFree,
                'carrier' => 'Correios',
            ];
        }

        // Sort by price then deadline
        usort($options, fn ($a, $b) => $a['priceCents'] <=> $b['priceCents'] ?: $a['deadlineDays'] <=> $b['deadlineDays']);

        return [
            'destination' => $destination,
            'options' => $options,
            'missingForFreeCents' => $missingForFree,
        ];
    }
}

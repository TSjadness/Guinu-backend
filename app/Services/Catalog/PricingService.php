<?php

namespace App\Services\Catalog;

class PricingService
{
    /** Math.round(cents × p / 100) — matches utils/money.ts percentOf */
    public static function percentOf(int $cents, float $percent): int
    {
        return (int) round($cents * $percent / 100);
    }

    /** Pix price: priceCents - percentOf(priceCents, discountPercent) */
    public static function pixPrice(int $priceCents, float $pixDiscountPercent): int
    {
        return $priceCents - static::percentOf($priceCents, $pixDiscountPercent);
    }

    /**
     * Compute installment options.
     * Base: products - coupon + shipping (passed in as $totalCents).
     * Returns array of {count, valueCents, totalCents, interestFree}.
     *
     * @param  array{maxInstallments:int,interestFreeInstallments:int,monthlyInterestPercent:float,minInstallmentCents:int}  $settings
     * @return array<int,array{count:int,valueCents:int,totalCents:int,interestFree:bool}>
     */
    public static function installments(int $totalCents, array $settings): array
    {
        $max = (int) ($settings['maxInstallments'] ?? 6);
        $free = (int) ($settings['interestFreeInstallments'] ?? 3);
        $rate = ((float) ($settings['monthlyInterestPercent'] ?? 2.49)) / 100;
        $minCents = (int) ($settings['minInstallmentCents'] ?? 5000);

        $options = [];

        for ($n = 1; $n <= $max; $n++) {
            if ($n <= $free) {
                $installmentCents = (int) ceil($totalCents / $n);
                $installmentTotal = $totalCents;
                $interestFree = true;
            } else {
                // Tabela Price: i / (1 − (1+i)^−n)
                $factor = $rate / (1 - pow(1 + $rate, -$n));
                $installmentCents = (int) ceil($totalCents * $factor);
                $installmentTotal = $installmentCents * $n;
                $interestFree = false;
            }

            if ($n > 1 && $installmentCents < $minCents) {
                break;
            }

            $options[] = [
                'count' => $n,
                'valueCents' => $installmentCents,
                'totalCents' => $installmentTotal,
                'interestFree' => $interestFree,
            ];
        }

        return $options;
    }

    /**
     * Best interest-free option for displaying on the product card.
     * Returns the highest count interest-free installment where count > 1.
     *
     * @param  array{maxInstallments:int,interestFreeInstallments:int,monthlyInterestPercent:float,minInstallmentCents:int}  $settings
     * @return array{count:int,valueCents:int}|null
     */
    public static function bestInstallment(int $totalCents, array $settings): ?array
    {
        $options = static::installments($totalCents, $settings);
        $interestFreeMultiple = array_values(array_filter(
            $options,
            fn ($o) => $o['interestFree'] && $o['count'] > 1
        ));

        if (empty($interestFreeMultiple)) {
            return null;
        }

        $best = end($interestFreeMultiple);

        return ['count' => $best['count'], 'valueCents' => $best['valueCents']];
    }

    /**
     * Determine effective price (considering active promotion).
     *
     * @return array{priceCents:int,compareAtCents:int|null,onSale:bool}
     */
    public static function effectivePrice(
        int $productPriceCents,
        ?int $variantPriceCents,
        ?int $promotionPriceCents,
        ?\DateTimeInterface $promotionStartsAt,
        ?\DateTimeInterface $promotionEndsAt,
    ): array {
        $baseCents = $variantPriceCents ?? $productPriceCents;

        $now = now();
        $promoActive = $promotionPriceCents !== null
            && $promotionPriceCents < $baseCents
            && ($promotionStartsAt === null || $now->gte($promotionStartsAt))
            && ($promotionEndsAt === null || $now->lte($promotionEndsAt));

        if ($promoActive) {
            return [
                'priceCents' => $promotionPriceCents,
                'compareAtCents' => $baseCents,
                'onSale' => true,
            ];
        }

        return [
            'priceCents' => $baseCents,
            'compareAtCents' => null,
            'onSale' => false,
        ];
    }
}

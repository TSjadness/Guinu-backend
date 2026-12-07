<?php

namespace App\Support;

class Money
{
    /**
     * Math.round equivalent: half-up rounding (0.5 rounds up).
     * percentOf(16990, 5) = round(16990 * 5 / 100) = round(849.5) = 850
     */
    public static function percentOf(int $cents, float $percent): int
    {
        return (int) round($cents * $percent / 100, mode: PHP_ROUND_HALF_UP);
    }

    /**
     * Largest-remainder allocation so parts always sum to $total exactly.
     *
     * @param  array<int>  $weights  positive integers (e.g. item totals)
     * @return array<int> cents per weight, same order as $weights
     */
    public static function allocateProportionally(int $total, array $weights): array
    {
        if (empty($weights)) {
            return [];
        }

        $sum = array_sum($weights);

        if ($sum === 0) {
            $count = count($weights);
            $base = intdiv($total, $count);
            $remainder = $total - $base * $count;
            $result = array_fill(0, $count, $base);
            for ($i = 0; $i < $remainder; $i++) {
                $result[$i]++;
            }

            return $result;
        }

        $parts = [];
        $remainders = [];

        foreach ($weights as $i => $weight) {
            $exact = $total * $weight / $sum;
            $parts[$i] = (int) floor($exact);
            $remainders[$i] = $exact - $parts[$i];
        }

        $distributed = array_sum($parts);
        $leftover = $total - $distributed;

        arsort($remainders);
        foreach (array_keys($remainders) as $i) {
            if ($leftover <= 0) {
                break;
            }
            $parts[$i]++;
            $leftover--;
        }

        ksort($parts);

        return array_values($parts);
    }

    /**
     * @param  array{maxInstallments:int, interestFreeInstallments:int, monthlyInterestPercent:float, minInstallmentCents:int}  $settings
     * @return array<array{count:int, valueCents:int, totalCents:int, interestFree:bool}>
     */
    public static function installmentOptions(int $total, array $settings): array
    {
        $options = [];

        for ($n = 1; $n <= $settings['maxInstallments']; $n++) {
            $interestFree = $n <= $settings['interestFreeInstallments'];

            if ($interestFree) {
                $valueCents = (int) ceil($total / $n);
                $totalCents = $valueCents * $n;
            } else {
                $i = $settings['monthlyInterestPercent'] / 100;
                // Price table: parcela = ceil(total * i / (1 - (1+i)^-n))
                $valueCents = (int) ceil($total * $i / (1 - (1 + $i) ** -$n));
                $totalCents = $valueCents * $n;
            }

            if ($valueCents < $settings['minInstallmentCents']) {
                break;
            }

            $options[] = [
                'count' => $n,
                'valueCents' => $valueCents,
                'totalCents' => $totalCents,
                'interestFree' => $interestFree,
            ];
        }

        return $options;
    }
}

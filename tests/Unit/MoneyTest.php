<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_percent_of_rounds_half_up(): void
    {
        // 5% de 16990 = 849.5 → arredonda para 850
        $this->assertSame(850, Money::percentOf(16990, 5));
    }

    public function test_percent_of_exact(): void
    {
        $this->assertSame(1000, Money::percentOf(10000, 10));
    }

    public function test_percent_of_rounds_down_when_below_half(): void
    {
        // 10% de 16994 = 1699.4 → 1699
        $this->assertSame(1699, Money::percentOf(16994, 10));
    }

    public function test_allocate_proportionally_sums_to_total(): void
    {
        $weights = [16990, 16990]; // 2 itens iguais
        $parts = Money::allocateProportionally(33980, $weights);

        $this->assertSame(33980, array_sum($parts));
        $this->assertCount(2, $parts);
        $this->assertSame([16990, 16990], $parts);
    }

    public function test_allocate_proportionally_distributes_remainder(): void
    {
        // 100 rateado entre [1, 1, 1] = [34, 33, 33]
        $parts = Money::allocateProportionally(100, [1, 1, 1]);

        $this->assertSame(100, array_sum($parts));
        $this->assertSame([34, 33, 33], $parts);
    }

    public function test_allocate_proportionally_weighted(): void
    {
        // 1000 entre [3, 1] = [750, 250]
        $parts = Money::allocateProportionally(1000, [3, 1]);

        $this->assertSame(1000, array_sum($parts));
        $this->assertSame([750, 250], $parts);
    }

    public function test_allocate_proportionally_odd_remainder(): void
    {
        // 10 entre [1, 1] = [5, 5]
        $parts = Money::allocateProportionally(10, [1, 1]);

        $this->assertSame(10, array_sum($parts));
        $this->assertSame([5, 5], $parts);
    }

    public function test_allocate_proportionally_odd_total(): void
    {
        // 11 entre [1, 1] = [6, 5] (maior resto no primeiro)
        $parts = Money::allocateProportionally(11, [1, 1]);

        $this->assertSame(11, array_sum($parts));
        $this->assertSame([6, 5], $parts);
    }

    public function test_installment_options_interest_free(): void
    {
        $settings = [
            'maxInstallments' => 3,
            'interestFreeInstallments' => 3,
            'monthlyInterestPercent' => 2.49,
            'minInstallmentCents' => 5000,
        ];

        $options = Money::installmentOptions(32472, $settings);

        $this->assertCount(3, $options);
        $this->assertSame(1, $options[0]['count']);
        $this->assertTrue($options[0]['interestFree']);
        $this->assertSame(32472, $options[0]['totalCents']);

        $this->assertSame(2, $options[1]['count']);
        $this->assertSame(16236, $options[1]['valueCents']);

        $this->assertSame(3, $options[2]['count']);
        $this->assertSame(10824, $options[2]['valueCents']);
    }

    public function test_installment_options_stops_at_min_installment(): void
    {
        $settings = [
            'maxInstallments' => 6,
            'interestFreeInstallments' => 3,
            'monthlyInterestPercent' => 2.49,
            'minInstallmentCents' => 5000,
        ];

        // Total baixo força parada antes de 6x
        $options = Money::installmentOptions(9000, $settings);

        foreach ($options as $option) {
            $this->assertGreaterThanOrEqual(5000, $option['valueCents']);
        }
    }

    public function test_allocate_empty_weights_returns_empty(): void
    {
        $this->assertSame([], Money::allocateProportionally(100, []));
    }
}

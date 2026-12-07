<?php

namespace Database\Factories;

use App\Enums\CouponType;
use App\Models\Coupon;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('????##')),
            'name' => fake()->words(2, true),
            'description' => '',
            'type' => CouponType::Percent->value,
            'value' => fake()->numberBetween(5, 20),
            'min_subtotal_cents' => 0,
            'channel' => 'retail',
            'combinable_with_promotions' => false,
            'status' => 'active',
        ];
    }

    public function fixed(): static
    {
        return $this->state(fn () => [
            'type' => CouponType::Fixed->value,
            'value' => fake()->numberBetween(500, 5000),
        ]);
    }

    public function freeShipping(): static
    {
        return $this->state(fn () => [
            'type' => CouponType::FreeShipping->value,
            'value' => 0,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn () => [
            'ends_at' => now()->subDay(),
        ]);
    }
}

<?php

namespace Database\Factories;

use App\Models\GiftRule;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GiftRule>
 */
class GiftRuleFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->sentence(3),
            'gift' => fake()->word().' exclusivo',
            'min_orders' => fake()->numberBetween(1, 5),
            'min_purchase_cents' => fake()->numberBetween(0, 50000),
            'message_subject' => 'Um presente para você, {nome}',
            'message_body' => 'Olá, {nome}! Você ganhou um brinde: {brinde}.',
            'status' => 'active',
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => 'inactive']);
    }
}

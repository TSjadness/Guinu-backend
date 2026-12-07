<?php

namespace Database\Factories;

use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryItem>
 */
class InventoryItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'variant_id' => ProductVariant::factory(),
            'product_id' => Product::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('??-####-?-##')),
            'on_hand' => 10,
            'reserved' => 0,
            'min_stock' => 3,
        ];
    }

    public function outOfStock(): static
    {
        return $this->state(fn () => ['on_hand' => 0, 'reserved' => 0]);
    }

    public function lowStock(): static
    {
        return $this->state(fn () => ['on_hand' => 3, 'reserved' => 0]);
    }
}

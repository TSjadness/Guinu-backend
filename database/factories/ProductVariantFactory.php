<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('??-####-?-##')),
            'color_code' => fake()->randomElement(['white', 'black', 'navy', 'gray']),
            'size' => fake()->randomElement(['PP', 'P', 'M', 'G', 'GG', 'XGG']),
            'price_cents' => null,
            'wholesale_price_cents' => null,
            'min_stock' => 3,
            'active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['active' => false]);
    }
}

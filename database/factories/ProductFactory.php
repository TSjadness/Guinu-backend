<?php

namespace Database\Factories;

use App\Enums\ChannelScope;
use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'name' => ucwords($name),
            'slug' => Str::slug($name),
            'short_description' => fake()->sentence(),
            'description' => fake()->paragraphs(2, true),
            'sku_base' => strtoupper(fake()->unique()->bothify('??-####')),
            'brand' => 'GUINU',
            'category_id' => Category::factory(),
            'status' => ProductStatus::Active->value,
            'featured' => false,
            'is_new' => false,
            'channel' => ChannelScope::Retail->value,
            'cost_cents' => fake()->numberBetween(2000, 8000),
            'price_cents' => fake()->numberBetween(9900, 29900),
            'weight_grams' => 250,
            'length_cm' => 20,
            'width_cm' => 20,
            'height_cm' => 5,
            'published_at' => now(),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => [
            'status' => ProductStatus::Draft->value,
            'published_at' => null,
        ]);
    }

    public function wholesale(): static
    {
        return $this->state(fn () => [
            'channel' => ChannelScope::Wholesale->value,
            'wholesale_price_cents' => fake()->numberBetween(5000, 15000),
        ]);
    }

    public function onSale(): static
    {
        return $this->state(fn () => [
            'promotion_price_cents' => fake()->numberBetween(5900, 19900),
            'has_sales' => true,
        ]);
    }
}

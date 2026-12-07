<?php

namespace Database\Factories;

use App\Enums\ReviewStatus;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'customer_id' => Customer::factory(),
            'order_id' => Order::factory(),
            'author_name' => fake()->name(),
            'rating' => fake()->numberBetween(1, 5),
            'title' => fake()->sentence(4),
            'body' => fake()->paragraph(),
            'status' => ReviewStatus::Approved->value,
            'is_demo' => false,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => ['status' => ReviewStatus::Pending->value]);
    }
}

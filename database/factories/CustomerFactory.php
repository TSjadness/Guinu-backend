<?php

namespace Database\Factories;

use App\Enums\CustomerType;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'type' => CustomerType::Consumer->value,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'email_verified_at' => now(),
            'cpf' => null,
            'phone' => '11'.fake()->numerify('#########'),
            'birth_date' => fake()->dateTimeBetween('-60 years', '-18 years')->format('Y-m-d'),
            'status' => 'active',
            'marketing_opt_in' => fake()->boolean(),
            'is_demo' => false,
        ];
    }

    public function wholesaler(): static
    {
        return $this->state(fn () => ['type' => CustomerType::Wholesaler->value]);
    }

    public function withCpf(): static
    {
        return $this->state(fn () => ['cpf' => fake()->numerify('###########')]);
    }
}

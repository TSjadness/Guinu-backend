<?php

namespace Database\Factories;

use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    protected $model = Expense::class;

    public function definition(): array
    {
        return [
            'description' => fake()->sentence(3),
            'category' => fake()->randomElement([
                'Marketing',
                'Embalagens',
                'Frete e logística',
                'Plataforma e ferramentas',
                'Impostos e taxas',
                'Equipe',
                'Produção',
                'Outras',
            ]),
            'amount_cents' => fake()->numberBetween(1000, 500000),
            'date' => fake()->dateTimeBetween('-30 days', 'now')->format('Y-m-d'),
            'created_by' => User::factory(),
        ];
    }
}

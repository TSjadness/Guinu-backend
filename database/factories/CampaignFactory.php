<?php

namespace Database\Factories;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Campaign>
 */
class CampaignFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true),
            'mode' => 'builder',
            'format' => 'modal',
            'status' => CampaignStatus::Active->value,
            'priority' => fake()->numberBetween(0, 100),
            'audiences' => ['all'],
            'rules' => ['trigger' => 'immediate', 'pages' => 'home'],
            'link' => ['type' => 'internal', 'target' => '/', 'newTab' => false],
            'image' => null,
            'content' => ['title' => 'Oferta'],
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['status' => CampaignStatus::Draft->value]);
    }
}

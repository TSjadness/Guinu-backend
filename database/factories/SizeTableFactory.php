<?php

namespace Database\Factories;

use App\Enums\ActiveStatus;
use App\Enums\GarmentType;
use App\Models\SizeTable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SizeTable>
 */
class SizeTableFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Tabela '.fake()->unique()->word(),
            'garment_type' => GarmentType::Top->value,
            'status' => ActiveStatus::Active->value,
            'columns' => [['key' => 'torax', 'label' => 'Tórax']],
            'rows' => [['size' => 'M', 'values' => ['torax' => 50]]],
            'how_to_measure' => ['Meça o tórax na parte mais larga.'],
            'notes' => '',
            'fit_rule' => ['enabled' => false, 'bodyRanges' => [], 'easeCm' => ['slim' => 0, 'regular' => 2, 'loose' => 4]],
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['status' => ActiveStatus::Inactive->value]);
    }
}

<?php

namespace Database\Factories;

use App\Models\Banner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Banner>
 */
class BannerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'placement' => 'hero',
            'title' => fake()->sentence(3),
            'subtitle' => null,
            'eyebrow' => null,
            'image_desktop' => 'https://example.com/desktop.jpg',
            'image_mobile' => 'https://example.com/mobile.jpg',
            'image_alt' => fake()->sentence(4),
            'link' => '/produtos',
            'button_label' => null,
            'text_tone' => 'light',
            'align' => 'left',
            'status' => 'active',
            'sort_order' => fake()->numberBetween(1, 99),
        ];
    }
}

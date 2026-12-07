<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductColor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductColor>
 */
class ProductColorFactory extends Factory
{
    private static array $colors = [
        ['code' => 'white', 'name' => 'Branco', 'hex' => '#FFFFFF'],
        ['code' => 'black', 'name' => 'Preto', 'hex' => '#000000'],
        ['code' => 'navy', 'name' => 'Marinho', 'hex' => '#1C2B4A'],
        ['code' => 'gray', 'name' => 'Cinza', 'hex' => '#808080'],
        ['code' => 'khaki', 'name' => 'Cáqui', 'hex' => '#C3B091'],
    ];

    private static int $colorIndex = 0;

    public function definition(): array
    {
        $color = self::$colors[self::$colorIndex % count(self::$colors)];
        self::$colorIndex++;

        return [
            'product_id' => Product::factory(),
            'code' => $color['code'].'_'.fake()->unique()->numberBetween(1, 9999),
            'name' => $color['name'],
            'hex' => $color['hex'],
        ];
    }
}

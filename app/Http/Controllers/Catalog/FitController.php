<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FitController extends Controller
{
    /** Verificar adequação de tamanho para o cliente. */
    public function __invoke(string $slug, Request $request): JsonResponse
    {
        Product::visible()->where('slug', $slug)->firstOrFail();

        $request->validate([
            'heightCm' => ['required', 'integer', 'min:140', 'max:220'],
            'weightKg' => ['required', 'integer', 'min:40', 'max:180'],
            'usualSize' => ['nullable', 'string'],
            'fit' => ['required', Rule::in(['slim', 'regular', 'loose'])],
            'bodyMeasureCm' => ['nullable', 'integer', 'min:50', 'max:160'],
        ], [
            'heightCm.min' => 'Altura entre 140 e 220 cm.',
            'heightCm.max' => 'Altura entre 140 e 220 cm.',
            'weightKg.min' => 'Peso entre 40 e 180 kg.',
            'weightKg.max' => 'Peso entre 40 e 180 kg.',
            'bodyMeasureCm.min' => 'Medida entre 50 e 160 cm.',
            'bodyMeasureCm.max' => 'Medida entre 50 e 160 cm.',
        ]);

        // Simple mock recommendation until Sizebay integration
        $heightCm = $request->integer('heightCm');
        $weightKg = $request->integer('weightKg');
        $fit = $request->input('fit');

        $size = $this->recommendSize($heightCm, $weightKg, $fit);

        return response()->json(['data' => [
            'size' => $size,
            'confidence' => 'média',
            'reasons' => ['Baseado na sua altura e peso.'],
        ]]);
    }

    private function recommendSize(int $heightCm, int $weightKg, string $fit): string
    {
        // Simplified size recommendation based on height + weight
        $bmi = $weightKg / (($heightCm / 100) ** 2);

        $base = match (true) {
            $heightCm < 165 && $bmi < 23 => 'P',
            $heightCm < 170 && $bmi < 25 => 'M',
            $heightCm < 178 && $bmi < 27 => 'G',
            $heightCm < 184 => 'GG',
            default => 'XGG',
        };

        // Adjust for fit preference
        if ($fit === 'loose' && $base !== 'XGG') {
            $sizes = ['P', 'M', 'G', 'GG', 'XGG'];
            $idx = array_search($base, $sizes);
            $base = $sizes[min($idx + 1, count($sizes) - 1)];
        } elseif ($fit === 'slim' && $base !== 'P') {
            $sizes = ['P', 'M', 'G', 'GG', 'XGG'];
            $idx = array_search($base, $sizes);
            $base = $sizes[max($idx - 1, 0)];
        }

        return $base;
    }
}

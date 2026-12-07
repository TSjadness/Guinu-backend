<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SupportedCardBrand implements ValidationRule
{
    private const BRANDS = ['visa', 'mastercard', 'elo', 'amex', 'hipercard'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! in_array(strtolower((string) $value), self::BRANDS, strict: true)) {
            $fail('Bandeira do cartão não suportada.');
        }
    }
}

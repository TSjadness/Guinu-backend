<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SupportedCardBrand implements ValidationRule
{
    private const SUPPORTED = ['visa', 'mastercard', 'elo', 'amex', 'hipercard'];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $brand = static::detect((string) $value);

        if (! in_array($brand, self::SUPPORTED, strict: true)) {
            $fail('Bandeira do cartão não suportada.');
        }
    }

    public static function detect(string $number): string
    {
        $n = preg_replace('/\D/', '', $number);

        if (str_starts_with($n, '4')) {
            return 'visa';
        }
        if (preg_match('/^5[1-5]/', $n) || preg_match('/^2(2[2-9]|[3-6]\d|7[01])/', $n)) {
            return 'mastercard';
        }
        if (preg_match('/^3[47]/', $n)) {
            return 'amex';
        }
        if (preg_match('/^(636368|438935|504175|451416|636297|5067|4576|4011)/', $n)) {
            return 'elo';
        }
        if (preg_match('/^(606282|3841)/', $n)) {
            return 'hipercard';
        }

        return 'unknown';
    }
}

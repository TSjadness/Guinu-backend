<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Luhn implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        if (strlen($digits) < 13) {
            $fail('Número do cartão inválido.');

            return;
        }

        $sum = 0;
        $flip = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int) $digits[$i];
            if ($flip) {
                $n *= 2;
                if ($n > 9) {
                    $n -= 9;
                }
            }
            $sum += $n;
            $flip = ! $flip;
        }

        if ($sum % 10 !== 0) {
            $fail('Número do cartão inválido.');
        }
    }
}

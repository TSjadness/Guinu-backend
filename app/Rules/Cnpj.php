<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class Cnpj implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        if (strlen($digits) !== 14 || preg_match('/^(\d)\1{13}$/', $digits)) {
            $fail('CNPJ inválido.');

            return;
        }

        $weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        foreach ([$weights1, $weights2] as $idx => $weights) {
            $sum = 0;
            foreach ($weights as $pos => $w) {
                $sum += (int) $digits[$pos] * $w;
            }
            $rem = $sum % 11;
            $expected = $rem < 2 ? 0 : 11 - $rem;
            if ((int) $digits[12 + $idx] !== $expected) {
                $fail('CNPJ inválido.');

                return;
            }
        }
    }
}

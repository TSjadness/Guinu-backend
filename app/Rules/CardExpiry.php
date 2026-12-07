<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class CardExpiry implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', (string) $value, $m)) {
            $fail('Data de validade inválida.');

            return;
        }

        $month = (int) $m[1];
        $year = 2000 + (int) $m[2];
        $now = now();

        if ($year < $now->year || ($year === $now->year && $month < $now->month)) {
            $fail('Cartão vencido.');
        }
    }
}

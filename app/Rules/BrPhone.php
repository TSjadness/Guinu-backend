<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class BrPhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = preg_replace('/\D/', '', (string) $value);
        $len = strlen($digits);

        if ($len < 10 || $len > 11 || $digits[0] === '0') {
            $fail('Telefone inválido.');
        }
    }
}

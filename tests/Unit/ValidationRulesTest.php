<?php

namespace Tests\Unit;

use App\Rules\BrPhone;
use App\Rules\Cep;
use App\Rules\Cnpj;
use App\Rules\Cpf;
use App\Rules\Luhn;
use App\Rules\SupportedCardBrand;
use Closure;
use PHPUnit\Framework\TestCase;

class ValidationRulesTest extends TestCase
{
    private function passes(object $rule, mixed $value): bool
    {
        $failed = false;
        $fail = function () use (&$failed): void {
            $failed = true;
        };
        $rule->validate('field', $value, Closure::fromCallable($fail));

        return ! $failed;
    }

    // CPF

    public function test_cpf_valid(): void
    {
        $this->assertTrue($this->passes(new Cpf, '529.982.247-25'));
        $this->assertTrue($this->passes(new Cpf, '52998224725'));
    }

    public function test_cpf_invalid_sequence(): void
    {
        $this->assertFalse($this->passes(new Cpf, '111.111.111-11'));
    }

    public function test_cpf_wrong_digit(): void
    {
        $this->assertFalse($this->passes(new Cpf, '529.982.247-26'));
    }

    public function test_cpf_too_short(): void
    {
        $this->assertFalse($this->passes(new Cpf, '12345'));
    }

    // CNPJ

    public function test_cnpj_valid(): void
    {
        $this->assertTrue($this->passes(new Cnpj, '11.222.333/0001-81'));
        $this->assertTrue($this->passes(new Cnpj, '11222333000181'));
    }

    public function test_cnpj_all_same_digits(): void
    {
        $this->assertFalse($this->passes(new Cnpj, '11.111.111/1111-11'));
    }

    // CEP

    public function test_cep_valid(): void
    {
        $this->assertTrue($this->passes(new Cep, '01310100'));
        $this->assertTrue($this->passes(new Cep, '01310-100'));
    }

    public function test_cep_all_zeros(): void
    {
        $this->assertFalse($this->passes(new Cep, '00000000'));
    }

    public function test_cep_too_short(): void
    {
        $this->assertFalse($this->passes(new Cep, '0131010'));
    }

    // BrPhone

    public function test_br_phone_11_digits(): void
    {
        $this->assertTrue($this->passes(new BrPhone, '11999990000'));
    }

    public function test_br_phone_10_digits(): void
    {
        $this->assertTrue($this->passes(new BrPhone, '1133334444'));
    }

    public function test_br_phone_starts_with_zero(): void
    {
        $this->assertFalse($this->passes(new BrPhone, '01199990000'));
    }

    public function test_br_phone_too_short(): void
    {
        $this->assertFalse($this->passes(new BrPhone, '119999900'));
    }

    // Luhn

    public function test_luhn_valid_visa(): void
    {
        $this->assertTrue($this->passes(new Luhn, '4111111111111111'));
    }

    public function test_luhn_invalid(): void
    {
        $this->assertFalse($this->passes(new Luhn, '4111111111111112'));
    }

    public function test_luhn_too_short(): void
    {
        $this->assertFalse($this->passes(new Luhn, '411111'));
    }

    // SupportedCardBrand

    public function test_supported_brands(): void
    {
        $numbers = [
            '4111111111111111',   // visa
            '5500005555555559',   // mastercard
            '6363680000000020',   // elo (636368 prefix)
            '378282246310005',    // amex
            '6062826786276634',   // hipercard
        ];
        foreach ($numbers as $number) {
            $this->assertTrue($this->passes(new SupportedCardBrand, $number));
        }
    }

    public function test_unsupported_brand(): void
    {
        $this->assertFalse($this->passes(new SupportedCardBrand, '9000000000000000'));
    }
}

<?php

namespace App\Http\Requests\Account;

use App\Models\User;
use App\Rules\BrPhone;
use App\Rules\Cpf;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        $customer = $user->customer;

        $cpfRules = ['nullable', new Cpf];
        if ($customer && $customer->cpf) {
            $cpfRules[] = 'prohibited';
        }

        return [
            'name' => ['required', 'string', 'max:120', 'regex:/^\S+\s+\S+/u'],
            'phone' => ['required', 'string', new BrPhone],
            'cpf' => $cpfRules,
            'birthDate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before:today'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe seu nome completo.',
            'name.regex' => 'Informe nome e sobrenome.',
            'phone.required' => 'Informe seu telefone.',
            'cpf.prohibited' => 'O CPF não pode ser alterado. Entre em contato com o atendimento.',
            'birthDate.date_format' => 'Informe uma data de nascimento válida (AAAA-MM-DD).',
            'birthDate.after_or_equal' => 'Data de nascimento inválida.',
            'birthDate.before' => 'A data de nascimento deve ser no passado.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => cleanText($this->name),
        ]);
    }
}

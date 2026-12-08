<?php

namespace App\Http\Requests\Auth;

use App\Rules\BrPhone;
use App\Rules\Cpf;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', 'regex:/^\S+\s+\S+/u'],
            'email' => ['required', 'email:rfc', 'max:160', 'unique:customers,email'],
            'cpf' => ['required', 'string', new Cpf],
            'phone' => ['required', 'string', new BrPhone],
            'password' => ['required', 'string', 'min:8', 'max:72', 'regex:/[A-Za-z]/', 'regex:/\d/', 'confirmed'],
            'marketingOptIn' => ['boolean'],
            'acceptTerms' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Informe seu nome completo.',
            'name.regex' => 'Informe nome e sobrenome.',
            'email.required' => 'Informe seu e-mail.',
            'email.email' => 'Informe um e-mail válido.',
            'email.unique' => 'Este e-mail já está cadastrado.',
            'cpf.required' => 'Informe seu CPF.',
            'phone.required' => 'Informe seu telefone.',
            'password.required' => 'Informe a senha.',
            'password.min' => 'A senha deve ter pelo menos 8 caracteres.',
            'password.max' => 'A senha deve ter no máximo 72 caracteres.',
            'password.regex' => 'A senha deve conter pelo menos uma letra e um número.',
            'password.confirmed' => 'As senhas não conferem.',
            'acceptTerms.accepted' => 'Você precisa aceitar os termos de uso e privacidade.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => strtolower(trim((string) $this->email)),
            'name' => cleanText($this->name),
        ]);
    }
}

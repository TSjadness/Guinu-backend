<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

class DataDeletionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'password' => ['required', 'current_password'],
            'reason' => ['nullable', 'string', 'max:500'],
            'confirm' => ['accepted'],
        ];
    }

    public function messages(): array
    {
        return [
            'password.required' => 'Informe sua senha para confirmar.',
            'password.current_password' => 'Senha incorreta.',
            'confirm.accepted' => 'Você precisa confirmar a solicitação.',
        ];
    }
}

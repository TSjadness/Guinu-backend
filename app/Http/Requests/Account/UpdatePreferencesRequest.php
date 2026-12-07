<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'marketingOptIn' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'marketingOptIn.required' => 'Informe sua preferência de comunicação.',
            'marketingOptIn.boolean' => 'Valor inválido para preferência de comunicação.',
        ];
    }
}

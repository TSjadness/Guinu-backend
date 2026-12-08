<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

class ReplyToReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'min:1', 'max:800'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['string', 'max:700000'],
        ];
    }

    public function messages(): array
    {
        return [
            'text.required' => 'Informe a mensagem.',
            'text.max' => 'A mensagem deve ter no máximo 800 caracteres.',
            'photos.max' => 'Envie no máximo 5 fotos.',
        ];
    }
}

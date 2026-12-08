<?php

namespace App\Http\Requests\Account;

use Illuminate\Foundation\Http\FormRequest;

class CreateReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'orderId' => ['required', 'string'],
            'productId' => ['required', 'string'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'title' => ['required', 'string', 'min:1', 'max:80'],
            'body' => ['required', 'string', 'min:10', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'orderId.required' => 'Informe o pedido.',
            'productId.required' => 'Informe o produto.',
            'rating.required' => 'Escolha uma nota de 1 a 5.',
            'rating.min' => 'Escolha uma nota de 1 a 5.',
            'rating.max' => 'Escolha uma nota de 1 a 5.',
            'title.required' => 'Informe o título da avaliação.',
            'title.max' => 'O título deve ter no máximo 80 caracteres.',
            'body.required' => 'Escreva sua avaliação.',
            'body.min' => 'Escreva pelo menos 10 caracteres.',
            'body.max' => 'A avaliação deve ter no máximo 1000 caracteres.',
        ];
    }
}

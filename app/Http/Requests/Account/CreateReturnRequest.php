<?php

namespace App\Http\Requests\Account;

use App\Enums\ReturnType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'orderId' => ['required', 'string'],
            'type' => ['required', 'string', Rule::enum(ReturnType::class)],
            'reason' => ['required', 'string', 'max:120'],
            'details' => ['nullable', 'string', 'max:600'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['string', 'max:700000'],
            'items' => ['nullable', 'array'],
            'items.*.orderItemId' => ['required', 'string'],
            'items.*.qty' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'orderId.required' => 'Informe o pedido.',
            'type.required' => 'Informe o tipo de solicitação.',
            'reason.required' => 'Informe o motivo.',
            'reason.max' => 'O motivo deve ter no máximo 120 caracteres.',
            'details.max' => 'Os detalhes devem ter no máximo 600 caracteres.',
            'photos.max' => 'Envie no máximo 5 fotos.',
            'photos.*.max' => 'Cada foto deve ter no máximo 700.000 caracteres.',
            'items.*.qty.min' => 'A quantidade mínima é 1.',
        ];
    }
}

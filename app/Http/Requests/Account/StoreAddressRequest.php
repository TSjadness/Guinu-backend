<?php

namespace App\Http\Requests\Account;

use App\Rules\Cep;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAddressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'label' => ['required', 'string', 'max:40'],
            'recipient' => ['required', 'string', 'max:120'],
            'zipCode' => ['required', 'string', new Cep],
            'street' => ['required', 'string', 'max:160'],
            'number' => ['required', 'string', 'max:20'],
            'complement' => ['nullable', 'string', 'max:80'],
            'district' => ['required', 'string', 'max:80'],
            'city' => ['required', 'string', 'max:80'],
            'state' => ['required', 'string', Rule::in(BR_STATES)],
            'isDefault' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'label.required' => 'Informe um nome para o endereço.',
            'recipient.required' => 'Informe o destinatário.',
            'zipCode.required' => 'Informe o CEP.',
            'street.required' => 'Informe a rua.',
            'number.required' => 'Informe o número.',
            'district.required' => 'Informe o bairro.',
            'city.required' => 'Informe a cidade.',
            'state.required' => 'Informe o estado.',
            'state.in' => 'Estado inválido.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'zipCode' => preg_replace('/\D/', '', (string) $this->zipCode),
        ]);
    }
}

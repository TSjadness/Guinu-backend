<?php

namespace App\Http\Requests\Order;

use App\Rules\BrPhone;
use App\Rules\CardExpiry;
use App\Rules\Cpf;
use App\Rules\Luhn;
use App\Rules\SupportedCardBrand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlaceOrderRequest extends FormRequest
{
    public function rules(): array
    {
        $paymentMethod = $this->input('payment.method');
        $isCard = in_array($paymentMethod, ['credit_card', 'debit_card']);

        return [
            'idempotencyKey' => ['required', 'string', 'min:8', 'max:80'],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.variantId' => ['required', 'string', 'max:80'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'couponCode' => ['nullable', 'string', 'max:40'],
            'expectedTotalCents' => ['required', 'integer', 'min:0'],
            'acceptTerms' => ['required', 'accepted'],

            'customer.name' => ['required', 'string', 'max:120', 'regex:/\S+\s+\S+/'],
            'customer.email' => ['required', 'email', 'max:160'],
            'customer.cpf' => ['required', 'string', new Cpf],
            'customer.phone' => ['required', 'string', new BrPhone],

            'address.zipCode' => ['required', 'string'],
            'address.recipient' => ['required', 'string', 'max:120'],
            'address.street' => ['required', 'string', 'max:160'],
            'address.number' => ['required', 'string', 'max:20'],
            'address.complement' => ['nullable', 'string', 'max:80'],
            'address.district' => ['required', 'string', 'max:80'],
            'address.city' => ['required', 'string', 'max:80'],
            'address.state' => ['required', 'string', 'size:2'],

            'shippingMethod' => ['required', 'string', Rule::in(['pac', 'sedex'])],

            'payment.method' => ['required', 'string', Rule::in(['pix', 'credit_card', 'debit_card'])],
            'payment.installments' => ['nullable', 'integer', 'min:1', 'max:24'],

            'payment.card.number' => [$isCard ? 'required' : 'nullable', 'string', new Luhn, new SupportedCardBrand],
            'payment.card.holderName' => [$isCard ? 'required' : 'nullable', 'string', 'max:80', 'regex:/\S+\s+\S+/'],
            'payment.card.expiry' => [$isCard ? 'required' : 'nullable', 'string', new CardExpiry],
            'payment.card.cvv' => [$isCard ? 'required' : 'nullable', 'string', 'regex:/^\d{3,4}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'customer.name.regex' => 'Informe nome e sobrenome.',
            'customer.email.email' => 'Informe um e-mail válido.',
            'customer.phone.required' => 'Telefone inválido.',
            'address.state.size' => 'UF inválida.',
            'shippingMethod.in' => 'Escolha a forma de entrega.',
            'payment.method.in' => 'Meio de pagamento indisponível.',
            'payment.card.holderName.regex' => 'Informe o nome como está no cartão.',
            'acceptTerms.accepted' => 'É preciso aceitar os termos de compra.',
            'lines.required' => 'Sua sacola está vazia.',
            'lines.min' => 'Sua sacola está vazia.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('customer.email')) {
            $this->merge(['customer' => array_merge($this->input('customer', []), [
                'email' => strtolower(trim($this->input('customer.email', ''))),
            ])]);
        }
    }
}

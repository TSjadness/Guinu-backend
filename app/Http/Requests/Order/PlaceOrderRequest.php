<?php

namespace App\Http\Requests\Order;

use App\Rules\BrPhone;
use App\Rules\Cpf;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlaceOrderRequest extends FormRequest
{
    public function rules(): array
    {
        $isCard = $this->input('payment.method') === 'credit_card';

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

            'payment.method' => ['required', 'string', Rule::in(['pix', 'credit_card'])],
            'payment.installments' => ['nullable', 'integer', 'min:1', 'max:24'],

            // Checkout transparente: o frontend tokeniza o cartão via MP.js (public
            // key) e envia apenas o token + a bandeira — o PAN nunca chega na API.
            'payment.cardToken' => [$isCard ? 'required' : 'nullable', 'string', 'max:255'],
            'payment.paymentMethodId' => [$isCard ? 'required' : 'nullable', 'string', 'max:40'],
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
            'payment.cardToken.required' => 'Não foi possível validar os dados do cartão.',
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

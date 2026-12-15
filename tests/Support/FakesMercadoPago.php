<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Http;

/**
 * Helpers para testar a integração com a Orders API do Mercado Pago sem
 * chamadas reais.
 */
trait FakesMercadoPago
{
    /** Define credenciais de teste no config (token + webhook secret). */
    protected function setMercadoPagoCredentials(string $secret = 'test-webhook-secret'): void
    {
        config([
            'services.mercadopago.base_url' => 'https://api.mercadopago.com',
            'services.mercadopago.access_token' => 'TEST-ACCESS-TOKEN',
            'services.mercadopago.public_key' => 'TEST-PUBLIC-KEY',
            'services.mercadopago.webhook_secret' => $secret,
            'services.mercadopago.environment' => 'sandbox',
        ]);
    }

    /**
     * Faz o fake do `POST /v1/orders` roteando pela natureza do corpo:
     * PIX → action_required (QR); token `tok-refused` → canceled; demais → processed.
     * `GET /v1/orders/{id}` responde com o status informado em $getStatus.
     */
    protected function fakeMercadoPago(string $getStatus = 'processed'): void
    {
        $this->setMercadoPagoCredentials();

        Http::fake([
            'api.mercadopago.com/v1/orders' => function ($request) {
                $pm = $request->data()['transactions']['payments'][0]['payment_method'] ?? [];

                if (($pm['id'] ?? null) === 'pix') {
                    return Http::response($this->mpPixOrder(), 201);
                }

                $refused = ($pm['token'] ?? null) === 'tok-refused';

                return Http::response($refused ? $this->mpCardOrder('canceled', 'cc_rejected') : $this->mpCardOrder('processed', 'accredited'), 201);
            },
            'api.mercadopago.com/v1/orders/*' => Http::response(
                ['id' => 'ORDTEST1', 'status' => $getStatus, 'status_detail' => 'accredited', 'transactions' => ['payments' => [['status_detail' => 'accredited']]]],
                200,
            ),
            'api.mercadopago.com/v1/payment_methods' => Http::response([['id' => 'pix'], ['id' => 'master']], 200),
        ]);
    }

    /** @return array<string,mixed> */
    protected function mpPixOrder(): array
    {
        return [
            'id' => 'ORDTEST1',
            'status' => 'action_required',
            'status_detail' => 'waiting_transfer',
            'transactions' => [
                'payments' => [[
                    'id' => 'PAYTEST1',
                    'status' => 'action_required',
                    'status_detail' => 'waiting_transfer',
                    'date_of_expiration' => now()->addMinutes(30)->toIso8601String(),
                    'payment_method' => [
                        'id' => 'pix',
                        'type' => 'bank_transfer',
                        'qr_code' => '00020126-PIX-COPIA-E-COLA',
                        'qr_code_base64' => 'iVBORw0KGgoBASE64==',
                        'ticket_url' => 'https://www.mercadopago.com.br/sandbox/ticket/ORDTEST1',
                    ],
                ]],
            ],
        ];
    }

    /** @return array<string,mixed> */
    protected function mpCardOrder(string $status, string $detail): array
    {
        return [
            'id' => 'ORDTEST2',
            'status' => $status,
            'status_detail' => $detail,
            'transactions' => [
                'payments' => [[
                    'id' => 'PAYTEST2',
                    'status' => $status,
                    'status_detail' => $detail,
                    'payment_method' => [
                        'id' => 'master',
                        'type' => 'credit_card',
                        'last_four_digits' => '6351',
                    ],
                ]],
            ],
        ];
    }

    /**
     * Gera o header x-signature válido para o manifesto do webhook do MP.
     */
    protected function mpSignature(string $dataId, string $requestId, string $ts, string $secret = 'test-webhook-secret'): string
    {
        $manifest = "id:{$dataId};request-id:{$requestId};ts:{$ts};";
        $hash = hash_hmac('sha256', $manifest, $secret);

        return "ts={$ts},v1={$hash}";
    }
}

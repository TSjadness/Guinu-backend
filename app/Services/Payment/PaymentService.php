<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Events\PaymentApproved;
use App\Events\PaymentFailed;
use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentStatusHistory;
use App\Services\Catalog\SettingsService;
use Illuminate\Support\Facades\Log;

/**
 * Orquestra a criação de pagamentos no Mercado Pago (Orders API).
 *
 * {@see create()} grava o registro pendente dentro da transação do pedido;
 * {@see process()} chama o gateway após o commit e reage ao resultado
 * (PIX aguarda webhook; cartão decide de forma síncrona).
 */
class PaymentService
{
    /**
     * Cria o registro de pagamento (sempre começa pendente). Chamado dentro da
     * transação que cria o pedido.
     */
    public static function create(Order $order, string $method, int $installments): Payment
    {
        // forceCreate: order_id/status/amount_cents/fee_cents ficam fora do $fillable.
        $payment = Payment::forceCreate([
            'order_id' => $order->id,
            'method' => $method,
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => $order->total_cents,
            'installments' => max(1, $installments),
            'fee_cents' => 0,
            'idempotency_key' => "pay:{$order->id}",
        ]);

        PaymentStatusHistory::create([
            'payment_id' => $payment->id,
            'from_status' => null,
            'to_status' => PaymentStatus::Pending->value,
        ]);

        return $payment;
    }

    /**
     * Cria o pedido no Mercado Pago e aplica o resultado. Chamar **após** o
     * commit da transação do pedido.
     *
     * @param  array{cardToken?:?string,paymentMethodId?:?string}  $context
     */
    public static function process(Payment $payment, string $method, array $context): void
    {
        $order = $payment->order;

        if (! $order) {
            return;
        }

        // Injeta as credenciais salvas no admin (cifradas no DB) no config antes
        // de falar com o gateway — senão o cliente HTTP vê o token vazio.
        PaymentSettingsService::applyToConfig();

        try {
            $response = MercadoPagoService::createOrder(
                static::buildPayload($order, $payment, $method, $context),
                $payment->idempotency_key,
            );
        } catch (DomainException $e) {
            Log::warning('Mercado Pago: falha ao criar pedido.', [
                'order_id' => $order->id,
                'message' => $e->getMessage(),
            ]);

            // Pagamento recusado/indisponível → cancela o pedido com mensagem amigável.
            event(new PaymentFailed($payment->fresh(), 'refused', $e->getMessage()));

            return;
        }

        static::applyGatewayResponse($payment, $response);
    }

    /**
     * Aplica a resposta da Orders API ao registro: guarda o id do pedido MP, o
     * payload relevante, dados de PIX/cartão e dispara os eventos conforme o
     * status retornado.
     *
     * @param  array<string,mixed>  $response
     */
    public static function applyGatewayResponse(Payment $payment, array $response): void
    {
        $orderStatus = (string) ($response['status'] ?? 'created');
        $target = static::mapOrderStatus($orderStatus);

        $txPayment = $response['transactions']['payments'][0] ?? [];
        $pm = $txPayment['payment_method'] ?? [];

        $attributes = [
            'gateway_id' => (string) ($response['id'] ?? $payment->gateway_id),
            'gateway_payload' => [
                'id' => $response['id'] ?? null,
                'status' => $orderStatus,
                'statusDetail' => $response['status_detail'] ?? ($txPayment['status_detail'] ?? null),
                'paymentId' => $txPayment['id'] ?? null,
                'paymentMethodId' => $pm['id'] ?? null,
                'qrCode' => $pm['qr_code'] ?? null,
                'qrCodeBase64' => $pm['qr_code_base64'] ?? null,
                'ticketUrl' => $pm['ticket_url'] ?? null,
            ],
        ];

        if ($payment->method->value === 'pix' && ! empty($pm['qr_code'])) {
            $attributes['pix_code'] = $pm['qr_code'];
            $expiresAt = $txPayment['date_of_expiration'] ?? null;
            if ($expiresAt) {
                $attributes['pix_expires_at'] = $expiresAt;
            } else {
                $pixExpirationMinutes = (int) (SettingsService::payments()['pixExpirationMinutes'] ?? 30);
                $attributes['pix_expires_at'] = $payment->pix_expires_at ?? now()->addMinutes($pixExpirationMinutes);
            }
        }

        if ($payment->method->value !== 'pix' && ! empty($pm['id'])) {
            $attributes['card_brand'] = $pm['id'];
            $attributes['card_last4'] = $pm['card']['last_four_digits'] ?? ($pm['last_four_digits'] ?? null);
        }

        // forceFill: $attributes inclui gateway_id (fora do $fillable de Payment).
        $payment->forceFill($attributes)->save();

        $fresh = $payment->fresh();

        if ($target === PaymentStatus::Approved) {
            event(new PaymentApproved($fresh));
        } elseif ($target === PaymentStatus::Refused || $target === PaymentStatus::Canceled) {
            $reason = $response['status_detail'] ?? ($txPayment['status_detail'] ?? null);
            event(new PaymentFailed($fresh, 'refused', $reason));
        } elseif ($target === PaymentStatus::Processing && $payment->status !== PaymentStatus::Processing) {
            static::recordStatus($payment, PaymentStatus::Processing);
        }
    }

    /**
     * Mapeia o `status` da Orders API para o status interno de pagamento.
     *
     * Orders: created, processed, action_required, processing, canceled.
     */
    public static function mapOrderStatus(string $orderStatus): PaymentStatus
    {
        return match ($orderStatus) {
            'processed' => PaymentStatus::Approved,
            'processing' => PaymentStatus::Processing,
            'canceled' => PaymentStatus::Refused,
            default => PaymentStatus::Pending, // created, action_required (PIX aguardando)
        };
    }

    /**
     * Monta o corpo da Orders API a partir do pedido. O valor vem sempre do
     * pedido (recalculado no servidor), nunca do cliente.
     *
     * @param  array{cardToken?:?string,paymentMethodId?:?string}  $context
     * @return array<string,mixed>
     */
    private static function buildPayload(Order $order, Payment $payment, string $method, array $context): array
    {
        $amount = number_format($order->total_cents / 100, 2, '.', '');
        [$firstName, $lastName] = static::splitName($order->customer_name);

        $paymentMethod = $method === 'pix'
            ? ['id' => 'pix', 'type' => 'bank_transfer']
            : [
                'id' => $context['paymentMethodId'] ?? null,
                'type' => 'credit_card',
                'token' => $context['cardToken'] ?? null,
                'installments' => max(1, $payment->installments),
            ];

        return [
            'type' => 'online',
            'processing_mode' => 'automatic',
            'external_reference' => (string) $order->id,
            'total_amount' => $amount,
            'payer' => [
                'email' => $order->customer_email,
                'first_name' => $firstName,
                'last_name' => $lastName,
                'identification' => [
                    'type' => 'CPF',
                    'number' => preg_replace('/\D/', '', (string) $order->customer_cpf),
                ],
            ],
            'transactions' => [
                'payments' => [[
                    'amount' => $amount,
                    'payment_method' => $paymentMethod,
                ]],
            ],
        ];
    }

    /**
     * @return array{0:string,1:string}
     */
    private static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $first = $parts[0] ?? $name;
        $last = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : $first;

        return [$first, $last];
    }

    private static function recordStatus(Payment $payment, PaymentStatus $to): void
    {
        $from = $payment->status;
        // forceFill: status fica fora do $fillable de Payment.
        $payment->forceFill(['status' => $to->value])->save();

        PaymentStatusHistory::create([
            'payment_id' => $payment->id,
            'from_status' => $from->value,
            'to_status' => $to->value,
        ]);
    }
}

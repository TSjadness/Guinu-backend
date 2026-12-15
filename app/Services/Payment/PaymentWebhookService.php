<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Events\PaymentApproved;
use App\Events\PaymentFailed;
use App\Models\Payment;
use Illuminate\Support\Facades\Log;

/**
 * Aplica uma notificação de pedido do Mercado Pago (Orders API).
 *
 * Idempotente: pagamentos já em estado final são ignorados. Nunca confia no
 * corpo da notificação para o status — sempre reconsulta o pedido na API.
 */
class PaymentWebhookService
{
    /**
     * @param  string  $mercadoPagoOrderId  Id do pedido MP (gravado em `payments.gateway_id`).
     * @return bool `true` se um pagamento foi encontrado e processado.
     */
    public static function handle(string $mercadoPagoOrderId): bool
    {
        $payment = Payment::where('gateway_id', $mercadoPagoOrderId)->first();

        if (! $payment) {
            return false;
        }

        // Já resolvido: nada a fazer (notificações duplicadas / fora de ordem).
        if ($payment->status->isFinal()) {
            return true;
        }

        $response = MercadoPagoService::getOrder($mercadoPagoOrderId);
        $orderStatus = (string) ($response['status'] ?? '');

        if ($orderStatus === '') {
            Log::warning('Mercado Pago webhook: status ausente na consulta.', [
                'payment_id' => $payment->id,
                'mp_order_id' => $mercadoPagoOrderId,
            ]);

            return true;
        }

        $target = PaymentService::mapOrderStatus($orderStatus);
        $detail = $response['status_detail'] ?? ($response['transactions']['payments'][0]['status_detail'] ?? null);

        if ($target === PaymentStatus::Approved) {
            event(new PaymentApproved($payment));
        } elseif (in_array($target, [PaymentStatus::Refused, PaymentStatus::Canceled, PaymentStatus::Refunded], true)) {
            $outcome = $target === PaymentStatus::Refunded ? 'canceled' : 'refused';
            event(new PaymentFailed($payment, $outcome, $detail));
        }

        return true;
    }
}

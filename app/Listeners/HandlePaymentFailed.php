<?php

namespace App\Listeners;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\PaymentFailed;
use App\Models\PaymentStatusHistory;
use App\Services\Order\OrderService;

class HandlePaymentFailed
{
    public function handle(PaymentFailed $event): void
    {
        $payment = $event->payment;
        $order = $payment->order;

        if (! $order || $order->status !== OrderStatus::AwaitingPayment) {
            return;
        }

        $newStatus = match ($event->outcome) {
            'refused' => PaymentStatus::Refused,
            'expired' => PaymentStatus::Expired,
            default => PaymentStatus::Canceled,
        };

        // forceFill: status fica fora do $fillable de Payment.
        $payment->forceFill([
            'status' => $newStatus->value,
            'refusal_reason' => $event->reason ?: null,
        ])->save();

        PaymentStatusHistory::create([
            'payment_id' => $payment->id,
            'from_status' => PaymentStatus::Pending->value,
            'to_status' => $newStatus->value,
            'note' => $event->reason ?: null,
        ]);

        $reason = match ($event->outcome) {
            'refused' => 'Pagamento recusado.'.($event->reason ? " {$event->reason}" : ''),
            'expired' => 'Pagamento não realizado no prazo.',
            default => 'Pagamento cancelado.',
        };

        OrderService::cancelOrder($order, $reason);
    }
}

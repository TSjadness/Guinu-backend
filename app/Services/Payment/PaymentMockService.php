<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Events\PaymentApproved;
use App\Events\PaymentFailed;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentStatusHistory;
use App\Services\Catalog\SettingsService;

class PaymentMockService
{
    /** Create a payment record (always starts pending). */
    public static function create(
        Order $order,
        string $method,
        ?array $card,
        int $installments,
    ): Payment {
        $settings = SettingsService::payments();
        $pixExpirationMinutes = (int) ($settings['pixExpirationMinutes'] ?? 30);

        $data = [
            'order_id' => $order->id,
            'method' => $method,
            'status' => PaymentStatus::Pending->value,
            'amount_cents' => $order->total_cents,
            'installments' => $installments,
            'fee_cents' => 0,
            'idempotency_key' => "pay:{$order->id}",
        ];

        if ($method === 'pix') {
            $data['pix_code'] = "GUINU-DEMO-PIX-{$order->id}-SEM-VALOR";
            $data['pix_expires_at'] = now()->addMinutes($pixExpirationMinutes);
        } elseif (in_array($method, ['credit_card', 'debit_card']) && $card !== null) {
            $data['card_brand'] = static::detectBrand($card['number']);
            $data['card_last4'] = substr(preg_replace('/\D/', '', $card['number']), -4);
            $data['card_holder_name'] = $card['holderName'] ?? null;
        }

        $payment = Payment::create($data);

        PaymentStatusHistory::create([
            'payment_id' => $payment->id,
            'from_status' => null,
            'to_status' => PaymentStatus::Pending->value,
        ]);

        return $payment;
    }

    /** Simulate the payment decision (call AFTER transaction commits). */
    public static function simulate(Payment $payment, string $method, ?array $card): void
    {
        if ($method === 'pix') {
            return; // Pix awaits webhook / expiry
        }

        if (! in_array($method, ['credit_card', 'debit_card']) || $card === null) {
            return;
        }

        $last4 = $payment->card_last4 ?? substr(preg_replace('/\D/', '', $card['number'] ?? ''), -4);

        match ($last4) {
            '0002' => event(new PaymentFailed($payment->fresh(), 'refused', 'Saldo insuficiente.')),
            '0003' => event(new PaymentFailed($payment->fresh(), 'refused', 'Cartão bloqueado.')),
            '0005' => static::setProcessing($payment),
            default => event(new PaymentApproved($payment->fresh())),
        };
    }

    private static function setProcessing(Payment $payment): void
    {
        $payment->update(['status' => PaymentStatus::Processing->value]);

        PaymentStatusHistory::create([
            'payment_id' => $payment->id,
            'from_status' => PaymentStatus::Pending->value,
            'to_status' => PaymentStatus::Processing->value,
        ]);
    }

    private static function detectBrand(string $number): string
    {
        $n = preg_replace('/\D/', '', $number);

        if (str_starts_with($n, '4')) {
            return 'visa';
        }
        if (preg_match('/^5[1-5]/', $n) || preg_match('/^2(2[2-9]|[3-6]\d|7[01])/', $n)) {
            return 'mastercard';
        }
        if (preg_match('/^3[47]/', $n)) {
            return 'amex';
        }
        if (preg_match('/^6(011|5)/', $n)) {
            return 'discover';
        }
        if (preg_match('/^(636368|438935|504175|451416|636297|5067|4576|4011)/', $n)) {
            return 'elo';
        }

        return 'unknown';
    }
}

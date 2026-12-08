<?php

namespace App\Jobs;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\PaymentFailed;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Catalog\SettingsService;
use App\Services\Order\OrderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SweepExpiredOrders implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $settings = SettingsService::payments();
        $cardMinutes = (int) ($settings['cardReservationMinutes'] ?? 15);

        // Expire card payments stuck in pending/processing past the reservation window
        $stalePayments = Payment::whereIn('status', [
            PaymentStatus::Pending->value,
            PaymentStatus::Processing->value,
        ])
            ->whereNull('pix_expires_at')
            ->where('created_at', '<', now()->subMinutes($cardMinutes))
            ->with('order')
            ->get();

        foreach ($stalePayments as $payment) {
            if ($payment->order && ! $payment->order->status->isFinal()) {
                event(new PaymentFailed($payment, 'expired'));
            }
        }

        // Cancel awaiting_payment orders with no active payment at all
        $orphanOrders = Order::where('status', OrderStatus::AwaitingPayment->value)
            ->where('created_at', '<', now()->subMinutes($cardMinutes + 5))
            ->whereDoesntHave('payments', function ($q): void {
                $q->whereIn('status', [
                    PaymentStatus::Pending->value,
                    PaymentStatus::Processing->value,
                    PaymentStatus::Approved->value,
                ]);
            })
            ->get();

        foreach ($orphanOrders as $order) {
            try {
                OrderService::cancelOrder($order, 'Pagamento expirado.');
            } catch (\Throwable) {
                // Skip; will retry next run
            }
        }
    }
}

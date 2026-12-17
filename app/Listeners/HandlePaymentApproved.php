<?php

namespace App\Listeners;

use App\Enums\CouponUsageStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TimelineEventType;
use App\Events\PaymentApproved;
use App\Models\CouponUsage;
use App\Models\OrderTimelineEntry;
use App\Models\PaymentStatusHistory;
use App\Services\Inventory\InventoryService;
use App\Services\Order\OrderService;
use Illuminate\Support\Facades\DB;

class HandlePaymentApproved
{
    public function handle(PaymentApproved $event): void
    {
        $payment = $event->payment;
        $order = $payment->order;

        if (! $order || $order->status !== OrderStatus::AwaitingPayment) {
            return;
        }

        DB::transaction(function () use ($payment, $order) {
            // Consume stock reservations
            $order->load('items');
            foreach ($order->items as $item) {
                if ($item->variant_id) {
                    InventoryService::consume($order->id, $item->variant_id, $item->qty);
                }
            }

            // Confirm coupon usage
            CouponUsage::where('order_id', $order->id)
                ->where('status', CouponUsageStatus::Reserved->value)
                ->update(['status' => CouponUsageStatus::Confirmed->value]);

            // Apply sale stats
            OrderService::applySaleStats($order, +1);

            // Update payment
            // forceFill: status/approved_at ficam fora do $fillable de Payment.
            $payment->forceFill([
                'status' => PaymentStatus::Approved->value,
                'approved_at' => now(),
            ])->save();

            PaymentStatusHistory::create([
                'payment_id' => $payment->id,
                'from_status' => PaymentStatus::Pending->value,
                'to_status' => PaymentStatus::Approved->value,
            ]);

            // Update order
            // forceFill: status/paid_at ficam fora do $fillable de Order.
            $order->forceFill([
                'status' => OrderStatus::PaymentApproved->value,
                'paid_at' => now(),
            ])->save();

            OrderTimelineEntry::create([
                'order_id' => $order->id,
                'type' => TimelineEventType::Payment->value,
                'actor_id' => 'system',
                'actor_name' => 'Sistema',
                'from_status' => OrderStatus::AwaitingPayment->value,
                'to_status' => OrderStatus::PaymentApproved->value,
                'message' => 'Pagamento aprovado.',
            ]);
        });
    }
}

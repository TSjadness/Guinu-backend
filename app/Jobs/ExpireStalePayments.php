<?php

namespace App\Jobs;

use App\Events\PaymentFailed;
use App\Models\Payment;
use App\Models\StockReservation;
use App\Services\Inventory\InventoryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ExpireStalePayments implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        // Expire Pix payments past their expiry time
        $expiredPayments = Payment::where('status', 'pending')
            ->whereNotNull('pix_expires_at')
            ->where('pix_expires_at', '<', now())
            ->with('order')
            ->get();

        foreach ($expiredPayments as $payment) {
            event(new PaymentFailed($payment, 'expired'));
        }

        // Release orphaned active reservations (past expiry, no matching pending payment)
        $staleReservations = StockReservation::where('status', 'active')
            ->where('expires_at', '<', now())
            ->get()
            ->groupBy('order_id');

        foreach ($staleReservations as $orderId => $reservations) {
            foreach ($reservations->groupBy('variant_id') as $variantId => $group) {
                try {
                    InventoryService::release((string) $orderId, (string) $variantId);
                } catch (\Throwable) {
                    // Skip failed releases; will retry next run
                }
            }
        }
    }
}

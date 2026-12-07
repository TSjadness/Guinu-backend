<?php

namespace App\Events;

use App\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

class PaymentFailed
{
    use Dispatchable;

    public function __construct(
        public readonly Payment $payment,
        public readonly string $outcome, // 'refused' | 'expired' | 'canceled'
        public readonly string $reason = '',
    ) {}
}

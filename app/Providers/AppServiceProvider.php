<?php

namespace App\Providers;

use App\Events\PaymentApproved;
use App\Events\PaymentFailed;
use App\Listeners\HandlePaymentApproved;
use App\Listeners\HandlePaymentFailed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Event::listen(PaymentApproved::class, HandlePaymentApproved::class);
        Event::listen(PaymentFailed::class, HandlePaymentFailed::class);
    }
}

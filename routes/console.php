<?php

use App\Jobs\ExpireStalePayments;
use App\Jobs\SweepExpiredOrders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new ExpireStalePayments)->everyMinute();
Schedule::job(new SweepExpiredOrders)->everyMinute();

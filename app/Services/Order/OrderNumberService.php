<?php

namespace App\Services\Order;

use Illuminate\Support\Facades\DB;

class OrderNumberService
{
    public static function generate(): string
    {
        $counter = DB::table('counters')
            ->where('id', 'order')
            ->lockForUpdate()
            ->first();

        if (! $counter) {
            DB::table('counters')->insert(['id' => 'order', 'value' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $value = 1;
        } else {
            $value = $counter->value + 1;
            DB::table('counters')->where('id', 'order')->update(['value' => $value, 'updated_at' => now()]);
        }

        return 'GN-'.str_pad((string) $value, 6, '0', STR_PAD_LEFT);
    }
}

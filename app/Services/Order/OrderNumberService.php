<?php

namespace App\Services\Order;

use Illuminate\Support\Facades\DB;

class OrderNumberService
{
    public static function generate(): string
    {
        return DB::transaction(function (): string {
            $counter = DB::table('counters')
                ->where('id', 'order')
                ->lockForUpdate()
                ->first();

            // Base pelo maior número já existente: robusto a pedidos criados fora do
            // contador (ex.: DemoSeeder), evitando colisão com a unique `orders.number`.
            $base = max((int) ($counter->value ?? 0), static::maxExistingNumber());
            $value = $base + 1;

            if (! $counter) {
                DB::table('counters')->insert(['id' => 'order', 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('counters')->where('id', 'order')->update(['value' => $value, 'updated_at' => now()]);
            }

            return 'GN-'.str_pad((string) $value, 6, '0', STR_PAD_LEFT);
        });
    }

    /** Maior sufixo numérico entre os números de pedido já gravados (0 se não houver). */
    private static function maxExistingNumber(): int
    {
        $max = DB::table('orders')
            ->where('number', 'like', 'GN-%')
            ->selectRaw('MAX(CAST(SUBSTRING(number, 4) AS UNSIGNED)) as max_num')
            ->value('max_num');

        return (int) ($max ?? 0);
    }
}

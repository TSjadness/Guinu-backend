<?php

namespace App\Services\Dashboard;

use App\Enums\Channel;
use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Enums\ReviewStatus;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\ReturnRequest;
use App\Models\Review;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardService
{
    public static function getDashboard(int $range = 30): array
    {
        $tz = 'America/Sao_Paulo';
        $now = Carbon::now($tz);
        $from = $now->copy()->subDays($range)->startOfDay();
        $prevFrom = $from->copy()->subDays($range);
        $prevTo = $from->copy()->subSecond();

        $kpis = static::computeKpis($from, $now, $tz);
        $prevKpis = static::computeKpis($prevFrom, $prevTo, $tz);

        $days = static::getDailySeries($from, $now, $tz);
        $pipeline = static::getPipeline();
        $pending = static::getPending();
        $topProducts = static::getTopProducts($from, $now);
        $lowStock = static::getLowStock();
        $recentOrders = static::getRecentOrders();
        $channels = static::getChannels($from, $now);

        return [
            'range' => $range,
            'from' => $from->utc()->toISOString(),
            'to' => $now->utc()->toISOString(),
            'kpis' => [
                'revenueCents' => ['value' => $kpis['revenueCents'], 'prev' => $prevKpis['revenueCents']],
                'orders' => ['value' => $kpis['orders'], 'prev' => $prevKpis['orders']],
                'averageTicketCents' => ['value' => $kpis['averageTicketCents'], 'prev' => $prevKpis['averageTicketCents']],
                'itemsSold' => ['value' => $kpis['itemsSold'], 'prev' => $prevKpis['itemsSold']],
                'refundsCents' => ['value' => $kpis['refundsCents'], 'prev' => $prevKpis['refundsCents']],
            ],
            'days' => $days,
            'channels' => $channels,
            'pipeline' => $pipeline,
            'pending' => $pending,
            'topProducts' => $topProducts,
            'lowStock' => $lowStock,
            'recentOrders' => $recentOrders,
        ];
    }

    private static function computeKpis(Carbon $from, Carbon $to, string $tz): array
    {
        $paidOrders = Order::whereBetween('paid_at', [$from->utc(), $to->utc()])
            ->whereNotIn('status', [OrderStatus::Canceled->value])
            ->get(['total_cents', 'is_exchange_replacement']);

        $revenue = $paidOrders->where('is_exchange_replacement', false)->sum('total_cents');
        $count = $paidOrders->where('is_exchange_replacement', false)->count();
        $items = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereBetween('orders.paid_at', [$from->utc(), $to->utc()])
            ->whereNotIn('orders.status', [OrderStatus::Canceled->value])
            ->sum('order_items.qty');

        $refunds = DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('payments.status', 'refunded')
            ->whereBetween('payments.updated_at', [$from->utc(), $to->utc()])
            ->sum('payments.amount_cents');

        return [
            'revenueCents' => (int) $revenue,
            'orders' => $count,
            'averageTicketCents' => $count > 0 ? (int) round($revenue / $count) : 0,
            'itemsSold' => (int) $items,
            'refundsCents' => (int) $refunds,
        ];
    }

    private static function getDailySeries(Carbon $from, Carbon $to, string $tz): array
    {
        $rows = DB::table('orders')
            ->selectRaw("DATE(CONVERT_TZ(paid_at, '+00:00', '-03:00')) as day_key, SUM(total_cents) as revenue, COUNT(*) as orders")
            ->whereBetween('paid_at', [$from->utc(), $to->utc()])
            ->whereNotIn('status', [OrderStatus::Canceled->value])
            ->where('is_exchange_replacement', false)
            ->groupByRaw("DATE(CONVERT_TZ(paid_at, '+00:00', '-03:00'))")
            ->orderBy('day_key')
            ->get()
            ->keyBy('day_key');

        $days = [];
        $cursor = $from->copy();
        while ($cursor->lte($to)) {
            $key = $cursor->format('Y-m-d');
            $row = $rows[$key] ?? null;
            $days[] = [
                'dayKey' => $key,
                'revenueCents' => $row ? (int) $row->revenue : 0,
                'orders' => $row ? (int) $row->orders : 0,
            ];
            $cursor->addDay();
        }

        return $days;
    }

    private static function getPipeline(): array
    {
        $counts = Order::selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status')
            ->all();

        return collect(OrderStatus::cases())->map(fn ($s) => [
            'status' => $s->value,
            'label' => $s->label(),
            'count' => (int) ($counts[$s->value] ?? 0),
        ])->all();
    }

    private static function getPending(): array
    {
        return [
            'awaitingPayment' => Order::where('status', OrderStatus::AwaitingPayment->value)->count(),
            'toPrepare' => Order::where('status', OrderStatus::PaymentApproved->value)->count(),
            'readyToShip' => Order::where('status', OrderStatus::ReadyToShip->value)->count(),
            'openReturns' => ReturnRequest::whereIn('status', [
                ReturnStatus::Requested->value,
                ReturnStatus::Approved->value,
                ReturnStatus::Received->value,
            ])->count(),
            'pendingReviews' => Review::where('status', ReviewStatus::Pending->value)->count(),
            'cancellationRequests' => ReturnRequest::where('type', ReturnType::Cancellation->value)
                ->whereIn('status', [ReturnStatus::Requested->value, ReturnStatus::Approved->value])
                ->count(),
        ];
    }

    private static function getTopProducts(Carbon $from, Carbon $to): array
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->selectRaw('order_items.product_id, order_items.product_name, SUM(order_items.qty) as qty_sold, SUM(order_items.total_cents) as revenue')
            ->whereBetween('orders.paid_at', [$from->utc(), $to->utc()])
            ->whereNotIn('orders.status', [OrderStatus::Canceled->value])
            ->groupBy('order_items.product_id', 'order_items.product_name')
            ->orderByDesc('revenue')
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'productId' => $r->product_id,
                'productName' => $r->product_name,
                'qtySold' => (int) $r->qty_sold,
                'revenueCents' => (int) $r->revenue,
            ])
            ->all();
    }

    private static function getChannels(Carbon $from, Carbon $to): array
    {
        $rows = Order::whereBetween('paid_at', [$from->utc(), $to->utc()])
            ->whereNotIn('status', [OrderStatus::Canceled->value])
            ->where('is_exchange_replacement', false)
            ->selectRaw('channel, SUM(total_cents) as total')
            ->groupBy('channel')
            ->pluck('total', 'channel')
            ->all();

        return [
            'retailCents' => (int) ($rows[Channel::Retail->value] ?? 0),
            'wholesaleCents' => (int) ($rows[Channel::Wholesale->value] ?? 0),
        ];
    }

    private static function getLowStock(): array
    {
        $rows = InventoryItem::with(['variant.product.colors'])
            ->whereRaw('on_hand - reserved <= min_stock')
            ->whereHas('variant', fn ($q) => $q->where('active', true))
            ->orderByRaw('on_hand - reserved ASC')
            ->limit(20)
            ->get();

        return [
            'total' => InventoryItem::whereRaw('on_hand - reserved <= min_stock')->whereHas('variant', fn ($q) => $q->where('active', true))->count(),
            'rows' => $rows->map(fn ($inv) => [
                'variantId' => $inv->variant_id,
                'productId' => $inv->variant?->product_id,
                'sku' => $inv->sku,
                'productName' => $inv->variant?->product?->name,
                'variantLabel' => static::variantLabel($inv->variant),
                'onHand' => (int) $inv->on_hand,
                'available' => $inv->available,
                'minStock' => $inv->min_stock,
                'level' => $inv->available <= 0 ? 'out' : 'low',
            ])->all(),
        ];
    }

    /** Rótulo "Cor · Tamanho" da variação (cor pelo nome, quando disponível). */
    private static function variantLabel(?ProductVariant $variant): string
    {
        if (! $variant) {
            return '';
        }

        $color = $variant->product?->colors->firstWhere('code', $variant->color_code)?->name ?? $variant->color_code;

        return trim(trim((string) $color).' · '.trim((string) $variant->size), ' ·');
    }

    private static function getRecentOrders(): array
    {
        return Order::with('payment')
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(fn ($o) => [
                'id' => $o->id,
                'number' => $o->number,
                'channel' => $o->channel->value,
                'customerName' => $o->customer_name,
                'status' => $o->status->value,
                'totalCents' => $o->total_cents,
                'paymentStatus' => $o->payment?->status?->value,
                'createdAt' => $o->created_at->toISOString(),
            ])
            ->all();
    }
}

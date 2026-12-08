<?php

namespace App\Services\Finance;

use App\Enums\OrderStatus;
use App\Exceptions\DomainException;
use App\Models\Expense;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class FinanceService
{
    public static function getFinance(int $range = 30): array
    {
        $tz = 'America/Sao_Paulo';
        $now = Carbon::now($tz);
        $from = $now->copy()->subDays($range)->startOfDay();

        $paidRows = DB::table('orders')
            ->join('order_items', 'orders.id', '=', 'order_items.order_id')
            ->join('payments', function ($j): void {
                $j->on('orders.id', '=', 'payments.order_id')
                    ->where('payments.status', 'approved');
            })
            ->whereBetween('orders.paid_at', [$from->utc(), $now->utc()])
            ->whereNotIn('orders.status', [OrderStatus::Canceled->value])
            ->where('orders.is_exchange_replacement', false)
            ->selectRaw('
                SUM(orders.total_cents) as gross,
                SUM(order_items.unit_cost_cents * order_items.qty) as cogs,
                SUM(COALESCE(payments.fee_cents, 0)) as fees
            ')
            ->first();

        $refunds = (int) DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('payments.status', 'refunded')
            ->whereBetween('payments.updated_at', [$from->utc(), $now->utc()])
            ->sum('payments.amount_cents');

        $expenses = (int) Expense::whereBetween('date', [$from->toDateString(), $now->toDateString()])->sum('amount_cents');

        $gross = (int) ($paidRows->gross ?? 0);
        $cogs = (int) ($paidRows->cogs ?? 0);
        $fees = (int) ($paidRows->fees ?? 0);
        $netRevenue = $gross - $refunds;
        $profit = $netRevenue - $fees - $cogs - $expenses;

        $paidOrders = DB::table('orders')
            ->whereBetween('paid_at', [$from->utc(), $now->utc()])
            ->whereNotIn('status', [OrderStatus::Canceled->value])
            ->where('is_exchange_replacement', false)
            ->count();

        return [
            'kpis' => [
                'grossCents' => $gross,
                'refundsCents' => $refunds,
                'netRevenueCents' => $netRevenue,
                'feesCents' => $fees,
                'cogsCents' => $cogs,
                'expensesCents' => $expenses,
                'profitCents' => $profit,
            ],
            'marginPercent' => $gross > 0 ? round(($profit / $gross) * 100, 2) : 0,
            'paidOrders' => $paidOrders,
            'byMethod' => static::byPaymentMethod($from, $now),
            'byCategory' => static::byCategory($from, $now),
            'days' => static::getDailySeries($from, $now),
            'ledger' => static::getLedger($from, $now),
        ];
    }

    public static function exportCsv(string $view, int $range): string
    {
        $tz = 'America/Sao_Paulo';
        $now = Carbon::now($tz);
        $from = $now->copy()->subDays($range)->startOfDay();

        if ($view === 'despesas') {
            $rows = Expense::whereBetween('date', [$from->toDateString(), $now->toDateString()])
                ->orderBy('date')
                ->get();

            $lines = ['Data,Despesa,Categoria,Valor (R$)'];
            foreach ($rows as $row) {
                $lines[] = implode(',', [
                    $row->date->format('d/m/Y'),
                    '"'.str_replace('"', '""', $row->description).'"',
                    '"'.($row->category ?? '').'"',
                    number_format($row->amount_cents / 100, 2, ',', '.'),
                ]);
            }
        } else {
            $ledger = static::getLedger($from, $now);
            $lines = ['Data,Tipo,Descrição,Valor (R$)'];
            foreach ($ledger as $entry) {
                $lines[] = implode(',', [
                    Carbon::parse($entry['at'])->setTimezone($tz)->format('d/m/Y'),
                    '"'.str_replace('"', '""', $entry['type']).'"',
                    '"'.str_replace('"', '""', $entry['description']).'"',
                    number_format($entry['amountCents'] / 100, 2, ',', '.'),
                ]);
            }
        }

        return implode("\n", $lines);
    }

    private static function byPaymentMethod(Carbon $from, Carbon $to): array
    {
        return DB::table('orders')
            ->whereBetween('paid_at', [$from->utc(), $to->utc()])
            ->whereNotIn('status', [OrderStatus::Canceled->value])
            ->where('is_exchange_replacement', false)
            ->selectRaw('payment_method, COUNT(*) as orders, SUM(total_cents) as revenue')
            ->groupBy('payment_method')
            ->get()
            ->map(fn ($r) => [
                'method' => $r->payment_method,
                'orders' => (int) $r->orders,
                'revenueCents' => (int) $r->revenue,
            ])
            ->all();
    }

    private static function byCategory(Carbon $from, Carbon $to): array
    {
        return DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->join('categories', 'categories.id', '=', 'products.category_id')
            ->whereBetween('orders.paid_at', [$from->utc(), $to->utc()])
            ->whereNotIn('orders.status', [OrderStatus::Canceled->value])
            ->selectRaw('categories.name as category, SUM(order_items.total_cents) as revenue')
            ->groupBy('categories.id', 'categories.name')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($r) => [
                'category' => $r->category,
                'revenueCents' => (int) $r->revenue,
            ])
            ->all();
    }

    private static function getDailySeries(Carbon $from, Carbon $to): array
    {
        $rows = DB::table('orders')
            ->selectRaw("DATE(CONVERT_TZ(paid_at, '+00:00', '-03:00')) as day_key, SUM(total_cents) as revenue")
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
            $days[] = ['dayKey' => $key, 'revenueCents' => $row ? (int) $row->revenue : 0];
            $cursor->addDay();
        }

        return $days;
    }

    private static function getLedger(Carbon $from, Carbon $to): array
    {
        $entries = [];

        // Revenue entries (paid orders)
        $orders = DB::table('orders')
            ->whereBetween('paid_at', [$from->utc(), $to->utc()])
            ->whereNotIn('status', [OrderStatus::Canceled->value])
            ->select(['id', 'number', 'paid_at', 'total_cents', 'payment_method'])
            ->orderBy('paid_at')
            ->get();

        foreach ($orders as $o) {
            $entries[] = [
                'type' => 'receita',
                'at' => $o->paid_at,
                'description' => "Pedido #{$o->number}",
                'amountCents' => (int) $o->total_cents,
            ];
        }

        // Expense entries
        $expenses = Expense::whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('date')
            ->get();

        foreach ($expenses as $e) {
            $entries[] = [
                'type' => 'despesa',
                'at' => $e->date->toDateString(),
                'description' => $e->description,
                'amountCents' => -(int) $e->amount_cents,
            ];
        }

        usort($entries, fn ($a, $b) => strcmp($a['at'], $b['at']));

        return $entries;
    }

    // ---- Expenses CRUD ----

    public static function listExpenses(array $filters = []): Collection
    {
        $q = Expense::orderByDesc('date');

        if (! empty($filters['from'])) {
            $q->where('date', '>=', $filters['from']);
        }

        if (! empty($filters['to'])) {
            $q->where('date', '<=', $filters['to']);
        }

        return $q->get();
    }

    public static function createExpense(array $data, User $actor): Expense
    {
        return Expense::create([
            'description' => $data['description'],
            'category' => $data['category'],
            'amount_cents' => $data['amountCents'],
            'date' => $data['date'],
            'created_by' => $actor->id,
        ]);
    }

    public static function updateExpense(string $id, array $data): Expense
    {
        $expense = Expense::find($id);
        if (! $expense) {
            throw DomainException::notFound('Despesa não encontrada.');
        }

        $expense->update([
            'description' => $data['description'] ?? $expense->description,
            'category' => $data['category'] ?? $expense->category,
            'amount_cents' => $data['amountCents'] ?? $expense->amount_cents,
            'date' => $data['date'] ?? $expense->date,
        ]);

        return $expense;
    }

    public static function deleteExpense(string $id): void
    {
        $expense = Expense::find($id);
        if (! $expense) {
            throw DomainException::notFound('Despesa não encontrada.');
        }

        $expense->delete();
    }
}

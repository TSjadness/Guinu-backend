<?php

namespace App\Services\Finance;

use App\Exceptions\DomainException;
use App\Models\Expense;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Financeiro (demonstrativo). Receita reconhecida na aprovação do pagamento;
 * estornos entram como valor negativo na data do estorno. Lucro estimado =
 * receita líquida − taxas dos meios de pagamento − custo das mercadorias
 * vendidas − despesas. Não substitui contabilidade nem apuração fiscal.
 */
class FinanceService
{
    private const TZ = 'America/Sao_Paulo';

    private const LEDGER_KIND_LABEL = [
        'sale' => 'Venda',
        'fee' => 'Taxa de pagamento',
        'refund' => 'Estorno',
        'expense' => 'Despesa',
    ];

    public static function getFinance(int $range = 30): array
    {
        $now = Carbon::now(self::TZ);
        $from = $now->copy()->subDays($range);
        $prevFrom = $from->copy()->subDays($range);

        [$payments, $orderCost, $orderMeta] = static::loadPayments();
        $expenses = Expense::orderByDesc('date')->get();

        $cogsOf = function (?string $orderId, int $amount, int $refunded) use ($orderCost, $orderMeta): int {
            $meta = $orderMeta[$orderId] ?? null;
            if ($meta === null || $meta['isExchangeReplacement']) {
                return 0;
            }
            $cost = $orderCost[$orderId] ?? 0;

            return $amount > 0 ? (int) round($cost * (1 - min(1, $refunded / $amount))) : $cost;
        };

        $figures = function (Carbon $a, Carbon $b) use ($payments, $expenses, $cogsOf): array {
            $gross = $refunds = $fees = $cogs = 0;
            foreach ($payments as $p) {
                if (static::inRange($p->approved_at, $a, $b)) {
                    $gross += (int) $p->amount_cents;
                    $fees += (int) $p->fee_cents;
                    $cogs += $cogsOf($p->order_id, (int) $p->amount_cents, (int) $p->refunded_cents);
                }
                if (static::inRange($p->refunded_at, $a, $b)) {
                    $refunds += (int) $p->refunded_cents;
                }
            }
            $spent = 0;
            foreach ($expenses as $e) {
                if (static::inExpenseRange($e->date, $a, $b)) {
                    $spent += (int) $e->amount_cents;
                }
            }
            $net = $gross - $refunds;

            return [
                'gross' => $gross,
                'refunds' => $refunds,
                'fees' => $fees,
                'cogs' => $cogs,
                'spent' => $spent,
                'net' => $net,
                'profit' => $net - $fees - $cogs - $spent,
            ];
        };

        $cur = $figures($from, $now);
        $prev = $figures($prevFrom, $from);
        $kpi = fn (string $key): array => ['value' => $cur[$key], 'previous' => $prev[$key]];

        // Por meio de pagamento, canal e dia.
        $methods = [];
        $byChannel = ['retail' => 0, 'wholesale' => 0];
        $byDay = static::initDays($from, $now);
        $paidOrders = 0;
        foreach ($payments as $p) {
            if (static::inRange($p->approved_at, $from, $now)) {
                $method = (string) $p->method;
                $row = $methods[$method] ?? ['method' => $method, 'count' => 0, 'grossCents' => 0, 'feesCents' => 0];
                $row['count']++;
                $row['grossCents'] += (int) $p->amount_cents;
                $row['feesCents'] += (int) $p->fee_cents;
                $methods[$method] = $row;

                $meta = $orderMeta[$p->order_id] ?? null;
                if ($meta !== null && ! $meta['isExchangeReplacement']) {
                    $byChannel[$meta['channel']] = ($byChannel[$meta['channel']] ?? 0) + (int) $p->amount_cents;
                    $paidOrders++;
                    static::bumpDay($byDay, $p->approved_at, (int) $p->amount_cents, 1);
                } else {
                    static::bumpDay($byDay, $p->approved_at, (int) $p->amount_cents, 0);
                }
            }
            static::bumpDay($byDay, $p->refunded_at, -(int) $p->refunded_cents, 0);
        }

        // Despesas por categoria (período atual).
        $categories = [];
        foreach ($expenses as $e) {
            if (static::inExpenseRange($e->date, $from, $now)) {
                $row = $categories[$e->category] ?? ['category' => $e->category, 'amountCents' => 0, 'count' => 0];
                $row['amountCents'] += (int) $e->amount_cents;
                $row['count']++;
                $categories[$e->category] = $row;
            }
        }

        usort($methods, fn ($a, $b) => $b['grossCents'] <=> $a['grossCents']);
        usort($categories, fn ($a, $b) => $b['amountCents'] <=> $a['amountCents']);

        return [
            'range' => $range,
            'from' => $from->clone()->utc()->toISOString(),
            'to' => $now->clone()->utc()->toISOString(),
            'kpis' => [
                'grossCents' => $kpi('gross'),
                'refundsCents' => $kpi('refunds'),
                'netRevenueCents' => $kpi('net'),
                'feesCents' => $kpi('fees'),
                'cogsCents' => $kpi('cogs'),
                'expensesCents' => $kpi('spent'),
                'profitCents' => $kpi('profit'),
            ],
            'marginPercent' => $cur['net'] > 0 ? round(($cur['profit'] / $cur['net']) * 1000) / 10 : 0,
            'paidOrders' => $paidOrders,
            'byMethod' => array_values($methods),
            'byChannel' => $byChannel,
            'byCategory' => array_values($categories),
            'days' => array_values($byDay),
            'ledger' => static::buildLedger($payments, $expenses, $orderMeta, $from, $now),
        ];
    }

    public static function exportCsv(string $view, int $range): string
    {
        $now = Carbon::now(self::TZ);

        if ($view === 'despesas') {
            $from = $now->copy()->subDays($range);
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
            $data = static::getFinance($range);
            $lines = ['Data,Tipo,Descrição,Valor (R$)'];
            foreach ($data['ledger'] as $entry) {
                $lines[] = implode(',', [
                    Carbon::parse($entry['at'])->setTimezone(self::TZ)->format('d/m/Y'),
                    '"'.(self::LEDGER_KIND_LABEL[$entry['kind']] ?? $entry['kind']).'"',
                    '"'.str_replace('"', '""', $entry['description']).'"',
                    number_format($entry['amountCents'] / 100, 2, ',', '.'),
                ]);
            }
        }

        return implode("\n", $lines);
    }

    /**
     * @return array{0: \Illuminate\Support\Collection, 1: array<string,int>, 2: array<string,array{channel:string,isExchangeReplacement:bool,number:string}>}
     */
    private static function loadPayments(): array
    {
        $payments = DB::table('payments')
            ->select(['id', 'order_id', 'method', 'amount_cents', 'fee_cents', 'refunded_cents', 'approved_at', 'refunded_at'])
            ->get();

        $orderIds = $payments->pluck('order_id')->unique()->filter()->values();

        $orderCost = DB::table('order_items')
            ->whereIn('order_id', $orderIds)
            ->selectRaw('order_id, SUM(unit_cost_cents * qty) as cost')
            ->groupBy('order_id')
            ->pluck('cost', 'order_id')
            ->map(fn ($c) => (int) $c)
            ->all();

        $orderMeta = DB::table('orders')
            ->whereIn('id', $orderIds)
            ->select(['id', 'channel', 'is_exchange_replacement', 'number'])
            ->get()
            ->mapWithKeys(fn ($o) => [$o->id => [
                'channel' => $o->channel,
                'isExchangeReplacement' => (bool) $o->is_exchange_replacement,
                'number' => $o->number,
            ]])
            ->all();

        return [$payments, $orderCost, $orderMeta];
    }

    private static function buildLedger($payments, $expenses, array $orderMeta, Carbon $from, Carbon $to): array
    {
        $ledger = [];
        foreach ($payments as $p) {
            $number = $orderMeta[$p->order_id]['number'] ?? '';
            if (static::inRange($p->approved_at, $from, $to) && $p->approved_at) {
                $at = Carbon::parse($p->approved_at)->utc()->toISOString();
                $ledger[] = ['id' => "sale-{$p->id}", 'at' => $at, 'kind' => 'sale', 'description' => "Pedido {$number}", 'orderId' => $p->order_id, 'amountCents' => (int) $p->amount_cents];
                if ((int) $p->fee_cents > 0) {
                    $ledger[] = ['id' => "fee-{$p->id}", 'at' => $at, 'kind' => 'fee', 'description' => "Taxa de pagamento — pedido {$number}", 'orderId' => $p->order_id, 'amountCents' => -(int) $p->fee_cents];
                }
            }
            if (static::inRange($p->refunded_at, $from, $to) && $p->refunded_at && (int) $p->refunded_cents > 0) {
                $ledger[] = ['id' => "refund-{$p->id}", 'at' => Carbon::parse($p->refunded_at)->utc()->toISOString(), 'kind' => 'refund', 'description' => "Estorno — pedido {$number}", 'orderId' => $p->order_id, 'amountCents' => -(int) $p->refunded_cents];
            }
        }
        foreach ($expenses as $e) {
            if (static::inExpenseRange($e->date, $from, $to)) {
                $ledger[] = ['id' => "expense-{$e->id}", 'at' => static::expenseTime($e->date)->utc()->toISOString(), 'kind' => 'expense', 'description' => "{$e->description} ({$e->category})", 'expenseId' => $e->id, 'amountCents' => -(int) $e->amount_cents];
            }
        }
        usort($ledger, fn ($a, $b) => strcmp($b['at'], $a['at']));

        return $ledger;
    }

    /**
     * @return array<string,array{date:string,revenueCents:int,orders:int}>
     */
    private static function initDays(Carbon $from, Carbon $to): array
    {
        $days = [];
        $cursor = $from->copy()->addDay();
        while ($cursor->lte($to->copy()->addSecond())) {
            $key = $cursor->copy()->min($to)->format('Y-m-d');
            $days[$key] = ['date' => $key, 'revenueCents' => 0, 'orders' => 0];
            $cursor->addDay();
        }

        return $days;
    }

    private static function bumpDay(array &$days, $iso, int $cents, int $orderCount): void
    {
        if (! $iso) {
            return;
        }
        $at = Carbon::parse($iso)->setTimezone(self::TZ);
        $key = $at->format('Y-m-d');
        if (! isset($days[$key])) {
            return;
        }
        $days[$key]['revenueCents'] += $cents;
        $days[$key]['orders'] += $orderCount;
    }

    private static function inRange($iso, Carbon $a, Carbon $b): bool
    {
        if (! $iso) {
            return false;
        }
        $t = Carbon::parse($iso);

        return $t->gte($a) && $t->lt($b);
    }

    private static function inExpenseRange($date, Carbon $a, Carbon $b): bool
    {
        $t = static::expenseTime($date);

        return $t->gte($a) && $t->lt($b);
    }

    /** Meia-noite "comercial" (meio-dia local) da data informada. */
    private static function expenseTime($date): Carbon
    {
        $day = $date instanceof Carbon ? $date->format('Y-m-d') : Carbon::parse($date)->format('Y-m-d');

        return Carbon::parse("{$day} 12:00:00", self::TZ);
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

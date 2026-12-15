<?php

namespace App\Services\Invoice;

use App\Exceptions\DomainException;
use App\Models\Invoice;
use App\Models\InvoiceHistory;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public static function listInvoices(): Collection
    {
        return Invoice::with('order')
            ->orderByDesc('created_at')
            ->get();
    }

    /** Série fiscal (demonstrativa) usada na numeração do documento. */
    public const SERIES = '1';

    public static function getInvoiceDraft(string $orderId, ?string $notes = null): Order
    {
        $order = Order::with('items')->find($orderId);
        if (! $order) {
            throw DomainException::notFound('Pedido não encontrado.');
        }

        return $order;
    }

    /** Próximo número da série sem gravar nada (prévia). */
    public static function peekNextNumber(): int
    {
        $counter = DB::table('counters')->where('id', 'invoice')->first();

        return (int) ($counter->value ?? 0) + 1;
    }

    public static function issueInvoice(string $orderId, User $actor, ?string $notes = null): Invoice
    {
        $order = Order::with('items')->find($orderId);
        if (! $order) {
            throw DomainException::notFound('Pedido não encontrado.');
        }

        $existingIssued = Invoice::where('order_id', $orderId)
            ->where('status', 'issued')
            ->exists();

        if ($existingIssued) {
            throw DomainException::conflict('Já existe uma nota fiscal emitida para este pedido.');
        }

        return DB::transaction(function () use ($order, $actor, $notes) {
            $number = static::generateNumber();

            /** @var Invoice $invoice */
            $invoice = Invoice::create([
                'order_id' => $order->id,
                'number' => $number,
                'series' => static::SERIES,
                'status' => 'issued',
                'is_demo' => true,
                'total_cents' => $order->total_cents,
                'notes' => $notes,
            ]);

            InvoiceHistory::create([
                'invoice_id' => $invoice->id,
                'status' => 'issued',
                'note' => 'Documento demonstrativo emitido.',
                'actor_name' => $actor->name,
            ]);

            return $invoice->load('order');
        });
    }

    public static function getInvoice(string $id): Invoice
    {
        $invoice = Invoice::with(['order.items', 'history' => fn ($q) => $q->orderBy('at')])->find($id);
        if (! $invoice) {
            throw DomainException::notFound('Nota fiscal não encontrada.');
        }

        return $invoice;
    }

    public static function updateNotes(string $id, string $notes): Invoice
    {
        $invoice = Invoice::find($id);
        if (! $invoice) {
            throw DomainException::notFound('Nota fiscal não encontrada.');
        }

        if ($invoice->status === 'canceled') {
            throw DomainException::businessRule('Não é possível editar uma nota fiscal cancelada.');
        }

        $invoice->update(['notes' => $notes]);

        return $invoice;
    }

    public static function cancelInvoice(string $id, string $reason, User $actor): Invoice
    {
        $invoice = Invoice::find($id);
        if (! $invoice) {
            throw DomainException::notFound('Nota fiscal não encontrada.');
        }

        if ($invoice->status === 'canceled') {
            throw DomainException::conflict('Nota fiscal já foi cancelada.');
        }

        return DB::transaction(function () use ($invoice, $reason, $actor) {
            $invoice->update(['status' => 'canceled']);

            InvoiceHistory::create([
                'invoice_id' => $invoice->id,
                'status' => 'canceled',
                'note' => $reason,
                'actor_name' => $actor->name,
            ]);

            return $invoice;
        });
    }

    private static function generateNumber(): int
    {
        $counter = DB::table('counters')
            ->where('id', 'invoice')
            ->lockForUpdate()
            ->first();

        if (! $counter) {
            DB::table('counters')->insert(['id' => 'invoice', 'value' => 1, 'created_at' => now(), 'updated_at' => now()]);

            return 1;
        }

        $value = $counter->value + 1;
        DB::table('counters')->where('id', 'invoice')->update(['value' => $value, 'updated_at' => now()]);

        return $value;
    }
}

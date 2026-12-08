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

    public static function getInvoiceDraft(string $orderId, ?string $notes = null): array
    {
        $order = Order::with('items')->find($orderId);
        if (! $order) {
            throw DomainException::notFound('Pedido não encontrado.');
        }

        return [
            'orderId' => $order->id,
            'orderNumber' => $order->number,
            'customerName' => $order->customer_name,
            'customerEmail' => $order->customer_email,
            'customerCpf' => $order->customer_cpf,
            'address' => [
                'recipient' => $order->ship_recipient,
                'zipCode' => $order->ship_zip_code,
                'street' => $order->ship_street,
                'number' => $order->ship_number,
                'complement' => $order->ship_complement,
                'district' => $order->ship_district,
                'city' => $order->ship_city,
                'state' => $order->ship_state,
            ],
            'items' => $order->items->map(fn ($item) => [
                'productName' => $item->product_name,
                'sku' => $item->sku,
                'qty' => $item->qty,
                'unitPriceCents' => $item->unit_price_cents,
                'totalCents' => $item->total_cents,
            ])->all(),
            'subtotalCents' => $order->subtotal_cents,
            'discountCents' => $order->discount_cents + $order->payment_discount_cents,
            'shippingCents' => $order->shipping_cents,
            'totalCents' => $order->total_cents,
            'notes' => $notes,
        ];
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
                'status' => 'issued',
                'is_demo' => true,
                'customer_name' => $order->customer_name,
                'customer_cpf' => $order->customer_cpf,
                'total_cents' => $order->total_cents,
                'notes' => $notes,
                'issued_at' => now(),
                'issued_by' => $actor->id,
            ]);

            InvoiceHistory::create([
                'invoice_id' => $invoice->id,
                'status' => 'issued',
                'actor_name' => $actor->name,
            ]);

            return $invoice;
        });
    }

    public static function getInvoice(string $id): Invoice
    {
        $invoice = Invoice::with(['order.items', 'history'])->find($id);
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
            $invoice->update([
                'status' => 'canceled',
                'cancel_reason' => $reason,
                'canceled_at' => now(),
            ]);

            InvoiceHistory::create([
                'invoice_id' => $invoice->id,
                'status' => 'canceled',
                'note' => $reason,
                'actor_name' => $actor->name,
            ]);

            return $invoice;
        });
    }

    private static function generateNumber(): string
    {
        $counter = DB::table('counters')
            ->where('id', 'invoice')
            ->lockForUpdate()
            ->first();

        if (! $counter) {
            DB::table('counters')->insert(['id' => 'invoice', 'value' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $value = 1;
        } else {
            $value = $counter->value + 1;
            DB::table('counters')->where('id', 'invoice')->update(['value' => $value, 'updated_at' => now()]);
        }

        return 'NF-'.str_pad((string) $value, 6, '0', STR_PAD_LEFT);
    }
}

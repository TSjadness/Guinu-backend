<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Invoice\InvoiceService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    /** Listar notas fiscais com filtros. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::View);

        $invoices = InvoiceService::listInvoices();

        return response()->json(['data' => $invoices->map(fn ($i) => [
            'id' => $i->id,
            'number' => $i->number,
            'orderId' => $i->order_id,
            'orderNumber' => $i->order?->number,
            'customerName' => $i->customer_name,
            'totalCents' => $i->total_cents,
            'status' => $i->status,
            'isDemo' => $i->is_demo,
            'issuedAt' => $i->issued_at ?? null,
            'createdAt' => $i->created_at->toISOString(),
        ])->all()]);
    }

    /** Gerar preview da nota fiscal antes da emissão. */
    public function draft(string $orderId, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::View);

        $draft = InvoiceService::getInvoiceDraft($orderId, $request->query('notes'));

        return response()->json(['data' => $draft]);
    }

    /** Emitir nota fiscal de um pedido. */
    public function issue(string $orderId, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::Create);

        $request->validate(['notes' => ['nullable', 'string', 'max:500']]);

        $invoice = InvoiceService::issueInvoice($orderId, $request->user(), $request->input('notes'));

        return response()->json(['data' => [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'status' => $invoice->status,
            'totalCents' => $invoice->total_cents,
            'issuedAt' => $invoice->issued_at ?? null,
        ]], 201);
    }

    /** Exibir detalhes de uma nota fiscal. */
    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::View);

        $invoice = InvoiceService::getInvoice($id);

        return response()->json(['data' => [
            'id' => $invoice->id,
            'number' => $invoice->number,
            'orderId' => $invoice->order_id,
            'customerName' => $invoice->customer_name,
            'customerCpf' => $invoice->customer_cpf,
            'totalCents' => $invoice->total_cents,
            'notes' => $invoice->notes,
            'status' => $invoice->status,
            'isDemo' => $invoice->is_demo,
            'issuedAt' => $invoice->issued_at ?? null,
            'canceledAt' => $invoice->canceled_at ?? null,
            'cancelReason' => $invoice->cancel_reason ?? null,
            'items' => $invoice->order?->items->map(fn ($i) => [
                'productName' => $i->product_name,
                'sku' => $i->sku,
                'qty' => $i->qty,
                'unitPriceCents' => $i->unit_price_cents,
                'totalCents' => $i->total_cents,
            ])->all() ?? [],
        ]]);
    }

    /** Atualizar observações de uma nota fiscal. */
    public function updateNotes(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::Edit);

        $request->validate(['notes' => ['required', 'string', 'max:500']]);

        $invoice = InvoiceService::updateNotes($id, $request->input('notes'));

        return response()->json(['data' => ['id' => $invoice->id, 'notes' => $invoice->notes]]);
    }

    /** Cancelar nota fiscal. */
    public function cancel(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::Edit);

        $request->validate(['reason' => ['required', 'string', 'min:5']]);

        $invoice = InvoiceService::cancelInvoice($id, $request->input('reason'), $request->user());

        return response()->json(['data' => ['id' => $invoice->id, 'status' => $invoice->status]]);
    }
}

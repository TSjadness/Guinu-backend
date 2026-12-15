<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\Invoice\InvoiceService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvoiceController extends Controller
{
    /** Pedidos pagos e não cancelados podem receber documento fiscal. */
    private const BILLABLE = [
        OrderStatus::PaymentApproved->value,
        OrderStatus::InPreparation->value,
        OrderStatus::ReadyToShip->value,
        OrderStatus::Shipped->value,
        OrderStatus::Delivered->value,
    ];

    /** Documentos emitidos + pedidos aguardando emissão. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::View);

        $invoices = InvoiceService::listInvoices()->load('history');

        $withIssued = $invoices->where('status', 'issued')->pluck('order_id')->flip();

        $pending = Order::whereIn('status', self::BILLABLE)
            ->where('is_exchange_replacement', false)
            ->where('is_test', false)
            ->whereNotIn('id', $withIssued->keys())
            ->orderByDesc('paid_at')
            ->get()
            ->map(fn (Order $o) => [
                'orderId' => $o->id,
                'orderNumber' => $o->number,
                'customerName' => $o->customer_name,
                'totalCents' => $o->total_cents,
                'status' => $o->status->value,
                'paidAt' => $o->paid_at?->toISOString(),
            ])
            ->values()
            ->all();

        return response()->json(['data' => [
            'series' => InvoiceService::SERIES,
            'invoices' => $invoices->map(fn (Invoice $i) => [
                'id' => $i->id,
                'number' => (int) $i->number,
                'series' => $i->series ?? InvoiceService::SERIES,
                'orderId' => $i->order_id,
                'orderNumber' => $i->order?->number,
                'customerName' => $i->order?->customer_name,
                'totalCents' => $i->total_cents,
                'status' => $i->status,
                'issuedAt' => $i->created_at->toISOString(),
                'canceledAt' => $i->history->firstWhere('status', 'canceled')?->at?->toISOString(),
            ])->values()->all(),
            'pending' => $pending,
        ]]);
    }

    /** Prévia (não grava): número provisório + dados fiscais da loja. */
    public function draft(string $orderId, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::View);

        $order = InvoiceService::getInvoiceDraft($orderId, $request->query('notes'));

        return response()->json(['data' => array_merge([
            'orderId' => $order->id,
            'number' => InvoiceService::peekNextNumber(),
            'series' => InvoiceService::SERIES,
            'status' => 'issued',
            'totalCents' => $order->total_cents,
            'notes' => $request->query('notes'),
            'isDemo' => true,
            'createdAt' => now()->toISOString(),
            'draft' => true,
        ], static::storeFiscal())]);
    }

    /** Emitir documento fiscal de um pedido. */
    public function issue(string $orderId, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::Create);

        $request->validate(['notes' => ['nullable', 'string', 'max:500']]);

        $invoice = InvoiceService::issueInvoice($orderId, $request->user(), $request->input('notes'));

        return response()->json(['data' => [
            'id' => $invoice->id,
            'orderId' => $invoice->order_id,
            'number' => (int) $invoice->number,
            'series' => $invoice->series ?? InvoiceService::SERIES,
            'status' => $invoice->status,
            'totalCents' => $invoice->total_cents,
            'notes' => $invoice->notes,
            'isDemo' => $invoice->is_demo,
            'createdAt' => $invoice->created_at->toISOString(),
        ]], 201);
    }

    /** Documento emitido, com histórico e dados fiscais da loja. */
    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::View);

        $invoice = InvoiceService::getInvoice($id);

        return response()->json(['data' => array_merge([
            'id' => $invoice->id,
            'orderId' => $invoice->order_id,
            'number' => (int) $invoice->number,
            'series' => $invoice->series ?? InvoiceService::SERIES,
            'status' => $invoice->status,
            'totalCents' => $invoice->total_cents,
            'notes' => $invoice->notes,
            'isDemo' => $invoice->is_demo,
            'createdAt' => $invoice->created_at->toISOString(),
            'history' => $invoice->history->map(fn ($h) => [
                'at' => $h->at?->toISOString(),
                'status' => $h->status,
                'note' => $h->note,
                'actorName' => $h->actor_name,
            ])->values()->all(),
        ], static::storeFiscal())]);
    }

    /** Atualizar observações de um documento. */
    public function updateNotes(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::Edit);

        $request->validate(['notes' => ['required', 'string', 'max:500']]);

        $invoice = InvoiceService::updateNotes($id, $request->input('notes'));

        return response()->json(['data' => ['id' => $invoice->id, 'notes' => $invoice->notes]]);
    }

    /** Cancelar documento. */
    public function cancel(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Invoices, PermissionAction::Edit);

        $request->validate(['reason' => ['required', 'string', 'min:5']]);

        $invoice = InvoiceService::cancelInvoice($id, $request->input('reason'), $request->user());

        return response()->json(['data' => ['id' => $invoice->id, 'status' => $invoice->status]]);
    }

    /**
     * Identidade fiscal da loja para o documento (demonstrativa; o backend ainda
     * não persiste o cadastro fiscal completo — mesmos defaults do snapshot).
     *
     * @return array{fiscal: array<string, string>, store: array<string, mixed>}
     */
    private static function storeFiscal(): array
    {
        return [
            'fiscal' => [
                'series' => InvoiceService::SERIES,
                'taxRegime' => 'simples',
                'defaultCfop' => '5102',
                'defaultNcm' => '',
            ],
            'store' => [
                'name' => 'GUINU ATACADÃO',
                'legalName' => 'GUINU ATACADÃO LTDA',
                'cnpj' => '42.044.752/0001-02',
                'stateRegistration' => '',
                'address' => [
                    'zipCode' => '55195021',
                    'street' => 'Rua São Paulo',
                    'number' => '780',
                    'district' => 'Cruz Alta',
                    'city' => 'Santa Cruz do Capibaribe',
                    'state' => 'PE',
                ],
            ],
        ];
    }
}

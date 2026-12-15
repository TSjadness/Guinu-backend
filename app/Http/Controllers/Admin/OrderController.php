<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Enums\ReturnStatus;
use App\Http\Controllers\Controller;
use App\Models\ReturnRequest;
use App\Services\Order\AdminOrderService;
use App\Support\AdminAbility;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    /** Listar pedidos com filtros e paginação. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Orders, PermissionAction::View);

        $orders = AdminOrderService::listOrders($request->query());

        // Tipo da solicitação aberta (cancelamento/troca/devolução) por pedido.
        $openRequestType = ReturnRequest::whereIn('order_id', $orders->pluck('id'))
            ->whereIn('status', [
                ReturnStatus::Requested->value,
                ReturnStatus::Approved->value,
                ReturnStatus::Received->value,
            ])
            ->orderBy('created_at')
            ->pluck('type', 'order_id');

        $data = $orders->map(fn ($o) => [
            'id' => $o->id,
            'number' => $o->number,
            'channel' => $o->channel?->value,
            'customerName' => $o->customer_name,
            'customerEmail' => $o->customer_email,
            'status' => $o->status->value,
            'itemsCount' => (int) ($o->items_sum_qty ?? 0),
            'paymentMethod' => $o->payment_method?->value,
            'paymentStatus' => $o->payment?->status?->value,
            'shippingMethod' => $o->shipping_method?->value,
            'trackingCode' => $o->tracking_code,
            'totalCents' => $o->total_cents,
            'openRequest' => $openRequestType[$o->id] ?? null,
            'isExchangeReplacement' => (bool) $o->is_exchange_replacement,
            'createdAt' => $o->created_at->toISOString(),
            'updatedAt' => $o->updated_at->toISOString(),
        ])->all();

        return response()->json([
            'data' => $data,
            'meta' => [
                'currentPage' => $orders->currentPage(),
                'lastPage' => $orders->lastPage(),
                'perPage' => $orders->perPage(),
                'total' => $orders->total(),
            ],
        ]);
    }

    /** Exibir detalhes completos de um pedido. */
    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Orders, PermissionAction::View);

        $order = AdminOrderService::getOrderDetail($id);

        return response()->json(['data' => [
            'id' => $order->id,
            'number' => $order->number,
            'channel' => $order->channel?->value,
            'status' => $order->status->value,
            'customerName' => $order->customer_name,
            'customerEmail' => $order->customer_email,
            'customerCpf' => $order->customer_cpf,
            'customerPhone' => $order->customer_phone,
            'customerId' => $order->customer_id,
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
            'shippingMethod' => $order->shipping_method?->value,
            'shippingDeadlineDays' => $order->shipping_deadline_days,
            'subtotalCents' => $order->subtotal_cents,
            'discountCents' => $order->discount_cents,
            'paymentDiscountCents' => $order->payment_discount_cents,
            'shippingCents' => $order->shipping_cents,
            'interestCents' => $order->interest_cents,
            'totalCents' => $order->total_cents,
            'couponCode' => $order->coupon_code,
            'paymentMethod' => $order->payment_method?->value,
            'installments' => $order->installments,
            'paidAt' => $order->paid_at?->toISOString(),
            'canceledAt' => $order->canceled_at?->toISOString(),
            'cancelReason' => $order->cancel_reason,
            'isExchangeReplacement' => $order->is_exchange_replacement,
            'createdAt' => $order->created_at->toISOString(),
            'items' => $order->items->map(fn ($i) => [
                'id' => $i->id,
                'productId' => $i->product_id,
                'variantId' => $i->variant_id,
                'productName' => $i->product_name,
                'sku' => $i->sku,
                'colorName' => $i->color_name,
                'size' => $i->size,
                'image' => $i->image,
                'qty' => $i->qty,
                'unitPriceCents' => $i->unit_price_cents,
                'unitCostCents' => $i->unit_cost_cents,
                'totalCents' => $i->total_cents,
            ])->all(),
            'payment' => $order->payment ? [
                'id' => $order->payment->id,
                'method' => $order->payment->method?->value,
                'status' => $order->payment->status?->value,
                'amountCents' => $order->payment->amount_cents,
                'installments' => $order->payment->installments,
                'cardBrand' => $order->payment->card_brand,
                'cardLast4' => $order->payment->card_last4,
                'approvedAt' => $order->payment->approved_at?->toISOString(),
                'refusalReason' => $order->payment->refusal_reason,
            ] : null,
            'timeline' => $order->timeline->map(fn ($t) => [
                'type' => $t->type?->value,
                'at' => Carbon::parse($t->at)->toISOString(),
                'actorName' => $t->actor_name,
                'fromStatus' => $t->from_status,
                'toStatus' => $t->to_status,
                'message' => $t->message,
                'internal' => $t->internal,
            ])->all(),
            'shipments' => $order->shipments->map(fn ($s) => [
                'id' => $s->id,
                'status' => $s->status?->value,
                'carrier' => $s->carrier,
                'trackingCode' => $s->tracking_code,
                'shippedAt' => $s->shipped_at ?? null,
                'deliveredAt' => $s->delivered_at ?? null,
                'events' => $s->events->map(fn ($e) => [
                    'at' => $e->at,
                    'description' => $e->description,
                    'location' => $e->location,
                ])->all(),
            ])->all(),
            'returns' => $order->returns->map(fn ($r) => [
                'id' => $r->id,
                'type' => $r->type->value,
                'status' => $r->status->value,
                'reason' => $r->reason,
                'createdAt' => $r->created_at?->toISOString(),
            ])->all(),
            'invoices' => $order->invoices->map(fn ($i) => [
                'id' => $i->id,
                'number' => $i->number,
                'status' => $i->status,
                'totalCents' => $i->total_cents,
            ])->all(),
            'emails' => ($order->relatedEmails ?? collect())->map(fn ($e) => [
                'id' => $e->id,
                'subject' => $e->subject,
                'template' => $e->template,
                'createdAt' => $e->created_at->toISOString(),
            ])->all(),
            'targets' => array_map(fn ($s) => $s->value, $order->status->allowedTransitions()),
        ]]);
    }

    /** Adicionar nota interna a um pedido. */
    public function addNote(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Orders, PermissionAction::Edit);

        $request->validate([
            'text' => ['required', 'string', 'min:1', 'max:1000'],
        ], [
            'text.required' => 'Escreva a nota.',
            'text.max' => 'Use no máximo 1000 caracteres.',
        ]);

        $entry = AdminOrderService::addNote($id, $request->input('text'), $request->user());

        return response()->json(['data' => [
            'id' => $entry->id,
            'type' => $entry->type?->value,
            'actorName' => $entry->actor_name,
            'message' => $entry->message,
            'internal' => $entry->internal,
            'at' => $entry->at?->toISOString() ?? now()->toISOString(),
        ]], 201);
    }

    /** Alterar status de um pedido. */
    public function changeStatus(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Orders, PermissionAction::Edit);

        $request->validate([
            'to' => ['required', 'string'],
            'trackingCode' => ['nullable', 'string'],
            'reason' => ['nullable', 'string'],
        ]);

        $order = AdminOrderService::changeStatus(
            $id,
            $request->input('to'),
            $request->user(),
            $request->input('trackingCode'),
            $request->input('reason'),
        );

        return response()->json(['data' => ['id' => $order->id, 'status' => $order->status->value]]);
    }

    /** Confirmar pagamento de um pedido. */
    public function confirmPayment(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Orders, PermissionAction::Edit);

        $order = AdminOrderService::confirmPayment($id, $request->user());

        return response()->json(['data' => ['id' => $order->id, 'status' => $order->status->value]]);
    }
}

<?php

namespace App\Http\Controllers\Account;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\Review;
use App\Services\Catalog\SettingsService;
use App\Services\Return\ReturnService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrdersController extends Controller
{
    /** Listar pedidos do cliente. */
    public function index(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user();

        $group = $request->query('group', 'all');
        $statuses = static::groupStatuses($group);

        $orders = $customer->orders()
            ->with(['items', 'payment'])
            ->when($statuses !== null, fn ($q) => $q->whereIn('status', $statuses))
            ->orderByDesc('created_at')
            ->get();

        // Pedidos com solicitação de troca/devolução/cancelamento ainda em aberto.
        $openRequestOrderIds = ReturnRequest::whereIn('order_id', $orders->pluck('id'))
            ->whereIn('status', [
                ReturnStatus::Requested->value,
                ReturnStatus::Approved->value,
                ReturnStatus::Received->value,
            ])
            ->pluck('order_id')
            ->flip();

        $data = $orders->map(fn (Order $order) => [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status->value,
            'createdAt' => $order->created_at->toISOString(),
            'totalCents' => $order->total_cents,
            'itemsCount' => (int) $order->items->sum('qty'),
            'images' => $order->items->pluck('image')->filter()->unique()->take(4)->values()->all(),
            'paymentMethod' => $order->payment_method?->value,
            'paymentStatus' => $order->payment?->status?->value,
            'trackingCode' => $order->tracking_code,
            'deliveredAt' => $order->delivered_at?->toISOString(),
            'hasOpenRequest' => $openRequestOrderIds->has($order->id),
            'items' => $order->items->take(3)->map(fn ($item) => [
                'productName' => $item->product_name,
                'image' => $item->image,
                'colorName' => $item->color_name,
                'size' => $item->size,
                'qty' => $item->qty,
            ])->values()->all(),
        ])->all();

        return response()->json(['data' => $data]);
    }

    /** Exibir detalhes de um pedido. */
    public function show(string $id, Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user();

        $order = $customer->orders()
            ->with([
                'items',
                'payment',
                'timeline' => fn ($q) => $q->where('internal', false)->orderBy('at'),
                'shipments.events',
            ])
            ->find($id);

        if (! $order) {
            abort(404, 'Pedido não encontrado.');
        }

        $items = $order->items->map(fn ($item) => [
            'id' => $item->id,
            'productId' => $item->product_id,
            'productName' => $item->product_name,
            'sku' => $item->sku,
            'colorName' => $item->color_name,
            'size' => $item->size,
            'image' => $item->image,
            'qty' => $item->qty,
            'unitPriceCents' => $item->unit_price_cents,
            'listPriceCents' => $item->list_price_cents,
            'totalCents' => $item->total_cents,
        ])->all();

        $payment = $order->payment;
        $paymentData = $payment ? [
            'method' => $payment->method?->value,
            'status' => $payment->status?->value,
            'amountCents' => $payment->amount_cents,
            'installments' => $payment->installments,
            'pixCode' => $payment->pix_code,
            'pixExpiresAt' => $payment->pix_expires_at?->toISOString(),
            'cardBrand' => $payment->card_brand,
            'cardLast4' => $payment->card_last4,
            'approvedAt' => $payment->approved_at?->toISOString(),
        ] : null;

        $timeline = $order->timeline->map(fn ($t) => [
            'type' => $t->type,
            'at' => Carbon::parse($t->at)->toISOString(),
            'actorName' => $t->actor_name,
            'fromStatus' => $t->from_status,
            'toStatus' => $t->to_status,
            'message' => $t->message,
        ])->all();

        $shipments = $order->shipments->map(fn ($s) => [
            'id' => $s->id,
            'status' => $s->status?->value,
            'carrier' => $s->carrier,
            'trackingCode' => $s->tracking_code,
            'estimatedAt' => $s->estimated_at ?? null,
            'shippedAt' => $s->shipped_at ?? null,
            'deliveredAt' => $s->delivered_at ?? null,
            'events' => $s->events->map(fn ($e) => [
                'at' => $e->at,
                'description' => $e->description,
                'location' => $e->location,
            ])->all(),
        ])->all();

        $returnableQuantities = $order->status === OrderStatus::Delivered
            ? ReturnService::computeReturnableQuantities($order)
            : [];

        $returnsSettings = SettingsService::returns();
        $windowDays = (int) ($returnsSettings['windowDays'] ?? 30);

        $actions = static::computeActions($order, $payment, $returnableQuantities, $windowDays);

        // Solicitações de troca/devolução deste pedido (shape igual ao /account/returns).
        $returns = ReturnRequest::where('order_id', $order->id)
            ->with(['items', 'photos', 'messages', 'history'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'orderId' => $r->order_id,
                'orderNumber' => $r->order_number,
                'type' => $r->type->value,
                'status' => $r->status->value,
                'reason' => $r->reason,
                'details' => $r->details,
                'awaitingCustomer' => $r->awaiting_customer,
                'refundCents' => $r->refund_cents,
                'reverseShippingCode' => $r->reverse_shipping_code,
                'createdAt' => $r->created_at->toISOString(),
                'items' => $r->items->map(fn ($i) => ['orderItemId' => $i->order_item_id, 'qty' => $i->qty])->all(),
                'photos' => $r->photos->map(fn ($p) => $p->src)->all(),
                'messages' => $r->messages->map(fn ($m) => [
                    'id' => $m->id,
                    'fromParty' => $m->from_party,
                    'authorName' => $m->author_name,
                    'text' => $m->text,
                    'requestsInfo' => $m->requests_info,
                    'at' => $m->at->toISOString(),
                ])->all(),
                'history' => $r->history->map(fn ($h) => [
                    'status' => $h->status,
                    'note' => $h->note,
                    'actorName' => $h->actor_name,
                    'at' => $h->at,
                ])->all(),
            ])->all();

        // Produtos que o cliente já avaliou (qualquer pedido).
        $reviewedProductIds = Review::where('customer_id', $customer->id)->pluck('product_id')->unique()->values()->all();

        return response()->json(['data' => [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status->value,
            'channel' => $order->channel->value,
            'trackingCode' => $order->tracking_code,
            'deliveredAt' => $order->delivered_at?->toISOString(),
            'shippedAt' => $order->shipped_at?->toISOString(),
            'customerName' => $order->customer_name,
            'customerEmail' => $order->customer_email,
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
            'createdAt' => $order->created_at->toISOString(),
            'items' => $items,
            'payment' => $paymentData,
            'timeline' => $timeline,
            'shipments' => $shipments,
            'actions' => $actions,
            'returnWindowDays' => $windowDays,
            'returnableQuantities' => $returnableQuantities,
            'returns' => $returns,
            'reviewedProductIds' => $reviewedProductIds,
        ]]);
    }

    /** @return string[]|null null = all */
    private static function groupStatuses(string $group): ?array
    {
        return match ($group) {
            'open' => [
                OrderStatus::AwaitingPayment->value,
                OrderStatus::PaymentApproved->value,
                OrderStatus::InPreparation->value,
                OrderStatus::ReadyToShip->value,
                OrderStatus::Shipped->value,
            ],
            'done' => [OrderStatus::Delivered->value],
            'canceled' => [OrderStatus::Canceled->value, OrderStatus::Returned->value],
            default => null,
        };
    }

    /** @param array<string, int> $returnableQuantities */
    private static function computeActions(
        Order $order,
        mixed $payment,
        array $returnableQuantities,
        int $windowDays
    ): array {
        $hasPendingCancellation = ReturnRequest::where('order_id', $order->id)
            ->where('type', ReturnType::Cancellation->value)
            ->where('status', '!=', ReturnStatus::Rejected->value)
            ->exists();

        $canPay = $payment
            && in_array($payment->status, [PaymentStatus::Pending, PaymentStatus::Processing], strict: true);

        $canCancel = $order->status === OrderStatus::AwaitingPayment;

        $cancellableStatuses = [
            OrderStatus::PaymentApproved,
            OrderStatus::InPreparation,
            OrderStatus::ReadyToShip,
        ];
        $canRequestCancellation = in_array($order->status, $cancellableStatuses, strict: true)
            && ! $hasPendingCancellation;

        $withinWindow = $order->delivered_at
            && abs(now()->diffInDays($order->delivered_at)) <= $windowDays;

        $hasReturnableQty = count(array_filter($returnableQuantities, fn ($qty) => $qty > 0)) > 0;

        $canRequestReturn = $order->status === OrderStatus::Delivered
            && $withinWindow
            && $hasReturnableQty;

        $canReview = $order->status === OrderStatus::Delivered;

        return [
            'pay' => $canPay,
            'cancel' => $canCancel,
            'requestCancellation' => $canRequestCancellation,
            'requestReturn' => $canRequestReturn,
            'review' => $canReview,
            'cancellationPending' => $hasPendingCancellation,
        ];
    }
}

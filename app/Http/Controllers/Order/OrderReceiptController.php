<?php

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OrderReceiptController extends Controller
{
    /** Retornar recibo do pedido. */
    public function __invoke(string $id, Request $request): JsonResponse
    {
        $order = Order::with([
            'items',
            'payment',
            'timeline' => fn ($q) => $q->where('internal', false)->orderBy('at'),
        ])->find($id);

        if (! $order) {
            abort(404, 'Pedido não encontrado.');
        }

        $user = Auth::guard('sanctum')->user();

        // Pedido vinculado a uma conta só é visível ao próprio cliente autenticado.
        // Pedido de convidado (customer_id null) permanece acessível pelo UUID —
        // é a confirmação pós-checkout, antes de existir sessão.
        if ($order->customer_id !== null) {
            if (! $user instanceof Customer || $order->customer_id !== $user->id) {
                abort(403, 'Acesso negado.');
            }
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
            'pixQrCodeBase64' => $payment->gateway_payload['qrCodeBase64'] ?? null,
            'pixTicketUrl' => $payment->gateway_payload['ticketUrl'] ?? null,
            'cardBrand' => $payment->card_brand,
            'cardLast4' => $payment->card_last4,
            'refusalReason' => $payment->refusal_reason,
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

        return response()->json(['data' => [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status->value,
            'channel' => $order->channel->value,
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
        ]]);
    }
}

<?php

namespace App\Http\Controllers\Order;

use App\Http\Controllers\Controller;
use App\Http\Requests\Order\PlaceOrderRequest;
use App\Models\Customer;
use App\Services\Order\OrderService;
use Illuminate\Http\JsonResponse;

class PlaceOrderController extends Controller
{
    /** Criar novo pedido. */
    public function __invoke(PlaceOrderRequest $request): JsonResponse
    {
        $customer = $request->user() instanceof Customer ? $request->user() : null;
        $result = OrderService::placeOrder($request->validated(), $customer);

        $order = $result['order'];
        $payment = $result['payment'];

        $paymentData = [
            'id' => $payment?->id,
            'method' => $payment?->method?->value,
            'status' => $payment?->status?->value,
            'amountCents' => $payment?->amount_cents,
            'installments' => $payment?->installments,
        ];

        if ($payment?->pix_code) {
            $paymentData['pixCode'] = $payment->pix_code;
            $paymentData['pixExpiresAt'] = $payment->pix_expires_at?->toISOString();
            $paymentData['pixQrCodeBase64'] = $payment->gateway_payload['qrCodeBase64'] ?? null;
            $paymentData['ticketUrl'] = $payment->gateway_payload['ticketUrl'] ?? null;
        }

        if ($payment?->card_last4) {
            $paymentData['cardBrand'] = $payment->card_brand;
            $paymentData['cardLast4'] = $payment->card_last4;
            $paymentData['refusalReason'] = $payment->refusal_reason;
        }

        return response()->json(['data' => [
            'orderId' => $order->id,
            'orderNumber' => $order->number,
            'status' => $order->status->value,
            'totalCents' => $order->total_cents,
            'payment' => $paymentData,
            'duplicate' => $result['duplicate'],
        ]], $result['duplicate'] ? 200 : 201);
    }
}

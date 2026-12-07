<?php

namespace App\Http\Controllers\Order;

use App\Enums\OrderStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Order\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderCancelController extends Controller
{
    public function __invoke(string $id, Request $request): JsonResponse
    {
        $order = Order::find($id);

        if (! $order) {
            abort(404, 'Pedido não encontrado.');
        }

        if ($order->status !== OrderStatus::AwaitingPayment) {
            throw DomainException::conflict(
                'Apenas pedidos aguardando pagamento podem ser cancelados pelo cliente.'
            );
        }

        OrderService::cancelOrder($order, 'Cancelado pelo cliente.');

        return response()->json(['data' => ['canceled' => true]]);
    }
}

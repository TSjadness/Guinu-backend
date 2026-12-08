<?php

namespace App\Http\Controllers\Order;

use App\Enums\OrderStatus;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Services\Order\OrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OrderCancelController extends Controller
{
    /** Cancelar pedido. */
    public function __invoke(string $id, Request $request): JsonResponse
    {
        $order = Order::find($id);

        if (! $order) {
            abort(404, 'Pedido não encontrado.');
        }

        $user = Auth::guard('sanctum')->user();

        if ($user instanceof Customer) {
            if ($order->customer_id !== $user->id) {
                abort(403, 'Acesso negado.');
            }
        } else {
            $request->validate(['email' => ['required', 'email']]);
            $email = strtolower(trim($request->input('email')));

            if (strtolower((string) $order->customer_email) !== $email) {
                abort(403, 'E-mail não corresponde ao pedido.');
            }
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

<?php

namespace App\Http\Controllers\Order;

use App\Enums\PaymentStatus;
use App\Events\PaymentApproved;
use App\Events\PaymentFailed;
use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PaymentSimulationController extends Controller
{
    /** Simular confirmação de pagamento (ambiente de desenvolvimento). */
    public function __invoke(string $id, Request $request): JsonResponse
    {
        if (! app()->isLocal() && ! app()->environment('staging', 'homolog')) {
            abort(404);
        }

        $request->validate([
            'action' => ['required', 'string', Rule::in(['approve', 'expire', 'refuse'])],
        ]);

        $order = Order::with('payment')->find($id);

        if (! $order) {
            abort(404, 'Pedido não encontrado.');
        }

        $payment = $order->payment;

        if (! $payment || ! in_array($payment->status->value, [PaymentStatus::Pending->value, PaymentStatus::Processing->value])) {
            abort(422, 'Pagamento já processado.');
        }

        match ($request->input('action')) {
            'approve' => event(new PaymentApproved($payment)),
            'expire' => event(new PaymentFailed($payment, 'expired')),
            'refuse' => event(new PaymentFailed($payment, 'refused', 'Simulação de recusa.')),
        };

        return response()->json(['data' => ['simulated' => true]]);
    }
}

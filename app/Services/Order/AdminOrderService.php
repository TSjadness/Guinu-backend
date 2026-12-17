<?php

namespace App\Services\Order;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TimelineEventType;
use App\Events\PaymentApproved;
use App\Exceptions\DomainException;
use App\Models\Email;
use App\Models\Order;
use App\Models\OrderTimelineEntry;
use App\Models\Shipment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AdminOrderService
{
    public static function listOrders(array $filters = []): LengthAwarePaginator
    {
        $q = Order::with(['payment'])->withSum('items', 'qty')->orderByDesc('created_at');

        if (! empty($filters['q'])) {
            $search = $filters['q'];
            $q->where(function ($w) use ($search): void {
                $w->where('number', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_email', 'like', "%{$search}%");
            });
        }

        if (! empty($filters['status'])) {
            $q->where('status', $filters['status']);
        }

        if (! empty($filters['channel'])) {
            $q->where('channel', $filters['channel']);
        }

        if (! empty($filters['paymentMethod'])) {
            $q->where('payment_method', $filters['paymentMethod']);
        }

        if (! empty($filters['from'])) {
            $q->where('created_at', '>=', Carbon::parse($filters['from'])->startOfDay()->setTimezone('America/Sao_Paulo'));
        }

        if (! empty($filters['to'])) {
            $q->where('created_at', '<=', Carbon::parse($filters['to'])->endOfDay()->setTimezone('America/Sao_Paulo'));
        }

        $perPage = (int) ($filters['per_page'] ?? 20);

        return $q->paginate(min($perPage, 100));
    }

    public static function getOrderDetail(string $id): Order
    {
        $order = Order::with([
            'items',
            'payments.statusHistory',
            'payment',
            'timeline' => fn ($q) => $q->orderBy('at'),
            'shipments.events',
            'returns.items',
            'returns.photos',
            'returns.messages',
            'returns.history',
            'invoices.history',
        ])->find($id);

        if (! $order) {
            throw DomainException::notFound('Pedido não encontrado.');
        }

        // Emails related to this order
        $order->setRelation('relatedEmails', Email::where('related_id', $order->id)->get());

        return $order;
    }

    public static function addNote(string $orderId, string $text, User $actor): OrderTimelineEntry
    {
        $order = Order::find($orderId);
        if (! $order) {
            throw DomainException::notFound('Pedido não encontrado.');
        }

        return OrderTimelineEntry::create([
            'order_id' => $order->id,
            'type' => TimelineEventType::Note->value,
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'internal' => true,
            'message' => $text,
        ]);
    }

    public static function changeStatus(string $orderId, string $to, User $actor, ?string $trackingCode = null, ?string $reason = null): Order
    {
        $order = Order::with('items')->find($orderId);
        if (! $order) {
            throw DomainException::notFound('Pedido não encontrado.');
        }

        $toStatus = OrderStatus::tryFrom($to);
        if (! $toStatus) {
            throw DomainException::validation("Status inválido: {$to}.");
        }

        // Block transitions that go through other flows
        if ($toStatus === OrderStatus::PaymentApproved) {
            throw DomainException::businessRule('A aprovação vem do pagamento. Use "Confirmar pagamento" para aprovar.');
        }

        if ($toStatus === OrderStatus::Returned) {
            throw DomainException::businessRule('Devoluções passam pelo fluxo de troca e devolução.');
        }

        // Cancelamento composto (D-18): pedidos em preparação ou prontos podem ser
        // cancelados direto; a reserva de estoque é liberada em OrderService::cancelOrder.
        $compositeCancel = $toStatus === OrderStatus::Canceled
            && in_array($order->status, [OrderStatus::InPreparation, OrderStatus::ReadyToShip], strict: true);

        if (! $compositeCancel && ! $order->status->canTransitionTo($toStatus)) {
            throw DomainException::invalidTransition($order->status->label(), $toStatus->label());
        }

        if ($toStatus === OrderStatus::Shipped && empty($trackingCode)) {
            throw DomainException::validation('Informe o código de rastreio para marcar como enviado.');
        }

        if ($toStatus === OrderStatus::Canceled && empty($reason)) {
            throw DomainException::validation('Informe o motivo do cancelamento.');
        }

        return DB::transaction(function () use ($order, $toStatus, $actor, $trackingCode, $reason) {
            $fromStatus = $order->status;

            if ($toStatus === OrderStatus::Canceled) {
                OrderService::cancelOrder($order, $reason ?? 'Cancelado pelo painel.');

                return $order->fresh();
            }

            $updates = ['status' => $toStatus->value];

            if ($toStatus === OrderStatus::Shipped) {
                $updates['shipped_at'] = now();

                // Create/update shipment
                $shipment = Shipment::where('order_id', $order->id)->first();
                if ($shipment) {
                    $shipment->update([
                        'tracking_code' => $trackingCode,
                        'status' => 'posted',
                    ]);
                } else {
                    Shipment::create([
                        'order_id' => $order->id,
                        'method' => $order->shipping_method?->value ?? 'pac',
                        'carrier' => 'Correios',
                        'tracking_code' => $trackingCode,
                        'status' => 'posted',
                        'price_cents' => $order->shipping_cents,
                        'deadline_days' => $order->shipping_deadline_days ?? 0,
                    ]);
                }
            }

            if ($toStatus === OrderStatus::Delivered) {
                $updates['delivered_at'] = now();
            }

            // forceFill: $updates inclui status (fora do $fillable de Order).
            $order->forceFill($updates)->save();

            OrderTimelineEntry::create([
                'order_id' => $order->id,
                'type' => TimelineEventType::StatusChanged->value,
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'from_status' => $fromStatus->value,
                'to_status' => $toStatus->value,
                'message' => static::statusChangeMessage($toStatus, $trackingCode),
            ]);

            return $order->fresh();
        });
    }

    public static function confirmPayment(string $orderId, User $actor): Order
    {
        $order = Order::with(['payment', 'items'])->find($orderId);
        if (! $order) {
            throw DomainException::notFound('Pedido não encontrado.');
        }

        if ($order->status !== OrderStatus::AwaitingPayment) {
            throw DomainException::businessRule('Apenas pedidos aguardando pagamento podem ter o pagamento confirmado manualmente.');
        }

        $payment = $order->payment;
        if (! $payment) {
            throw DomainException::businessRule('Pedido sem registro de pagamento.');
        }

        if (! in_array($payment->status, [PaymentStatus::Pending, PaymentStatus::Processing], strict: true)) {
            throw DomainException::businessRule('O pagamento já foi processado.');
        }

        // forceFill: status/approved_at ficam fora do $fillable de Payment.
        $payment->forceFill(['status' => PaymentStatus::Approved->value, 'approved_at' => now()])->save();

        event(new PaymentApproved($payment));

        return $order->fresh();
    }

    private static function statusChangeMessage(OrderStatus $status, ?string $trackingCode): string
    {
        return match ($status) {
            OrderStatus::InPreparation => 'Pedido em preparação.',
            OrderStatus::ReadyToShip => 'Pedido pronto para envio.',
            OrderStatus::Shipped => "Pedido enviado. Rastreio: {$trackingCode}",
            OrderStatus::Delivered => 'Pedido entregue.',
            default => "Status alterado para {$status->label()}.",
        };
    }
}

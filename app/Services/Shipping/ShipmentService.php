<?php

namespace App\Services\Shipping;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Enums\TimelineEventType;
use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\OrderTimelineEntry;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class ShipmentService
{
    public static function listDeliveries(): Collection
    {
        return Shipment::with(['order'])
            ->whereHas('order', fn ($q) => $q->whereIn('status', [
                OrderStatus::ReadyToShip->value,
                OrderStatus::Shipped->value,
            ]))
            ->orderByDesc('created_at')
            ->get();
    }

    public static function shipOrder(string $orderId, string $trackingCode, User $actor): Shipment
    {
        $order = Order::with('items')->find($orderId);
        if (! $order) {
            throw DomainException::notFound('Pedido não encontrado.');
        }

        if ($order->status !== OrderStatus::ReadyToShip) {
            throw DomainException::businessRule('Apenas pedidos prontos para envio podem ser despachados.');
        }

        return DB::transaction(function () use ($order, $trackingCode, $actor) {
            $shipment = Shipment::where('order_id', $order->id)->first();
            if ($shipment) {
                $shipment->update([
                    'tracking_code' => $trackingCode,
                    'status' => ShipmentStatus::Posted->value,
                    'shipped_at' => now(),
                ]);
            } else {
                $shipment = Shipment::create([
                    'order_id' => $order->id,
                    'tracking_code' => $trackingCode,
                    'carrier' => 'Correios',
                    'status' => ShipmentStatus::Posted->value,
                    'price_cents' => $order->shipping_cents,
                    'shipped_at' => now(),
                ]);
            }

            $order->update([
                'status' => OrderStatus::Shipped->value,
                'shipped_at' => now(),
            ]);

            OrderTimelineEntry::create([
                'order_id' => $order->id,
                'type' => TimelineEventType::StatusChanged->value,
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'from_status' => OrderStatus::ReadyToShip->value,
                'to_status' => OrderStatus::Shipped->value,
                'message' => "Pedido enviado. Rastreio: {$trackingCode}",
            ]);

            return $shipment;
        });
    }

    public static function advanceShipment(string $shipmentId, string $step, User $actor, ?string $note = null): Shipment
    {
        $allowedSteps = ['in_transit', 'out_for_delivery', 'delivered'];
        if (! in_array($step, $allowedSteps, strict: true)) {
            throw DomainException::validation("Etapa inválida: {$step}.");
        }

        $shipment = Shipment::with('order')->find($shipmentId);
        if (! $shipment) {
            throw DomainException::notFound('Remessa não encontrada.');
        }

        return DB::transaction(function () use ($shipment, $step, $actor, $note) {
            $statusMap = [
                'in_transit' => ShipmentStatus::InTransit->value,
                'out_for_delivery' => ShipmentStatus::OutForDelivery->value,
                'delivered' => ShipmentStatus::Delivered->value,
            ];

            $shipment->update(['status' => $statusMap[$step]]);

            ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'at' => now(),
                'description' => static::stepDescription($step),
                'location' => null,
                'note' => $note,
            ]);

            if ($step === 'delivered' && $shipment->order) {
                $order = $shipment->order;
                if ($order->status === OrderStatus::Shipped) {
                    $order->update([
                        'status' => OrderStatus::Delivered->value,
                        'delivered_at' => now(),
                    ]);

                    OrderTimelineEntry::create([
                        'order_id' => $order->id,
                        'type' => TimelineEventType::StatusChanged->value,
                        'actor_id' => $actor->id,
                        'actor_name' => $actor->name,
                        'from_status' => OrderStatus::Shipped->value,
                        'to_status' => OrderStatus::Delivered->value,
                        'message' => 'Pedido entregue.',
                    ]);
                }
            }

            return $shipment->fresh(['events', 'order']);
        });
    }

    public static function updateTrackingCode(string $shipmentId, string $trackingCode): Shipment
    {
        $shipment = Shipment::find($shipmentId);
        if (! $shipment) {
            throw DomainException::notFound('Remessa não encontrada.');
        }

        $shipment->update(['tracking_code' => $trackingCode]);

        return $shipment;
    }

    private static function stepDescription(string $step): string
    {
        return match ($step) {
            'in_transit' => 'Objeto em trânsito.',
            'out_for_delivery' => 'Objeto saiu para entrega.',
            'delivered' => 'Objeto entregue ao destinatário.',
            default => $step,
        };
    }
}

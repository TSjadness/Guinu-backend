<?php

namespace App\Services\Shipping;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Enums\TimelineEventType;
use App\Models\Order;
use App\Models\OrderTimelineEntry;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Services\Shipping\Contracts\ShippingCarrier;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Aplica um evento de webhook já normalizado (por um
 * {@see ShippingCarrier}) à remessa e ao pedido.
 *
 * Idempotente (dedupe por remessa + descrição) e tolerante a eventos fora de
 * ordem: o status da remessa só avança, nunca retrocede.
 */
class ShipmentWebhookService
{
    /** Ordem do trajeto para impedir retrocesso em eventos fora de ordem. */
    private const RANK = [
        'pending' => 0,
        'label_created' => 1,
        'posted' => 2,
        'in_transit' => 3,
        'out_for_delivery' => 4,
        'delivered' => 5,
        'returned' => 6,
    ];

    /**
     * @param  array{carrierOrderId:string,status:ShipmentStatus,description:string,tracking:?string,at:CarbonImmutable,orderSync:?string}  $event
     * @return bool `true` se uma remessa foi encontrada e processada.
     */
    public static function handle(array $event): bool
    {
        $shipment = Shipment::with('order')->where('superfrete_order_id', $event['carrierOrderId'])->first();

        if (! $shipment) {
            return false;
        }

        return DB::transaction(function () use ($shipment, $event): bool {
            // Dedupe: um evento por remessa (reentregas da transportadora são ignoradas).
            $alreadyProcessed = ShipmentEvent::where('shipment_id', $shipment->id)
                ->where('description', $event['description'])
                ->exists();

            if (! $alreadyProcessed) {
                ShipmentEvent::create([
                    'shipment_id' => $shipment->id,
                    'at' => $event['at'],
                    'status' => $event['status']->value,
                    'description' => $event['description'],
                    'location' => null,
                ]);
            }

            // Rastreio: preenche assim que a transportadora atribui.
            if ($event['tracking'] && $shipment->tracking_code !== $event['tracking']) {
                $shipment->tracking_code = $event['tracking'];
            }

            // Status da remessa só avança.
            $target = $event['status'];
            if ((self::RANK[$target->value] ?? 0) > (self::RANK[$shipment->status?->value ?? 'pending'] ?? 0)) {
                $shipment->status = $target;
            }

            $shipment->save();

            self::syncOrder($event, $shipment);

            return true;
        });
    }

    /**
     * @param  array<string,mixed>  $event
     */
    private static function syncOrder(array $event, Shipment $shipment): void
    {
        $order = $shipment->order;
        if (! $order) {
            return;
        }

        if ($event['tracking'] && ! $order->tracking_code) {
            $order->tracking_code = $event['tracking'];
        }

        $actorName = $shipment->carrier ?: 'Transportadora';

        if ($event['orderSync'] === 'posted' && $order->status === OrderStatus::ReadyToShip) {
            $order->status = OrderStatus::Shipped;
            $order->shipped_at ??= now();
            self::timeline($order, OrderStatus::ReadyToShip, OrderStatus::Shipped, 'Objeto postado.', $actorName);
        }

        if ($event['orderSync'] === 'delivered' && $order->status === OrderStatus::Shipped) {
            $order->status = OrderStatus::Delivered;
            $order->delivered_at ??= now();
            self::timeline($order, OrderStatus::Shipped, OrderStatus::Delivered, 'Objeto entregue.', $actorName);
        }

        $order->save();
    }

    private static function timeline(Order $order, OrderStatus $from, OrderStatus $to, string $message, string $actorName): void
    {
        OrderTimelineEntry::create([
            'order_id' => $order->id,
            'type' => TimelineEventType::StatusChanged->value,
            'actor_id' => null,
            'actor_name' => $actorName,
            'from_status' => $from->value,
            'to_status' => $to->value,
            'message' => $message,
        ]);
    }
}

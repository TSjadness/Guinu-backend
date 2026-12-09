<?php

namespace App\Services\Shipping;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Enums\TimelineEventType;
use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\OrderTimelineEntry;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\User;
use App\Services\Catalog\SettingsService;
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

    /** Mapeia o método de envio interno → código de serviço da SuperFrete. */
    private const SUPERFRETE_SERVICE_IDS = [
        'pac' => 1,
        'sedex' => 2,
    ];

    /**
     * Emite a etiqueta de um pedido na SuperFrete (cria → paga → rastreia → imprime)
     * e despacha o pedido. Usa a configuração de origem em Settings::shipping.
     */
    public static function emitLabel(string $orderId, User $actor): Shipment
    {
        $order = Order::with('items')->find($orderId);
        if (! $order) {
            throw DomainException::notFound('Pedido não encontrado.');
        }

        if ($order->status !== OrderStatus::ReadyToShip) {
            throw DomainException::businessRule('Apenas pedidos prontos para envio podem ser despachados.');
        }

        $service = self::SUPERFRETE_SERVICE_IDS[$order->shipping_method?->value] ?? null;
        if ($service === null) {
            throw DomainException::businessRule('Método de envio do pedido não é compatível com a emissão automática.');
        }

        // 1. Cria a etiqueta (status pending)
        $label = SuperFreteService::createLabel(static::buildCartPayload($order, $service));
        $superFreteId = $label['id'];

        // 2. Paga a etiqueta (checkout). O checkout debita o saldo e confirma a compra.
        $checkout = SuperFreteService::payLabel($superFreteId);
        $purchase = $checkout['purchase'] ?? [];

        if (($checkout['success'] ?? false) !== true || ($purchase['status'] ?? null) !== 'paid') {
            throw DomainException::businessRule(
                'Pagamento da etiqueta não confirmado na SuperFrete. Verifique o saldo da carteira.',
            );
        }

        // 3. Dados da compra confirmada. O rastreio pode vir vazio até os Correios
        //    atribuírem; nesse caso cai para o valido via order/info.
        $purchasedOrder = $purchase['orders'][0] ?? [];
        $trackingCode = ($purchasedOrder['tracking'] ?? '') ?: (SuperFreteService::orderInfo($superFreteId)['tracking'] ?? '') ?: null;
        $labelUrl = ($purchasedOrder['print']['url'] ?? null) ?: SuperFreteService::printTag([$superFreteId]);

        return DB::transaction(function () use ($order, $actor, $superFreteId, $trackingCode, $labelUrl, $label) {
            $shipment = Shipment::where('order_id', $order->id)->first();
            $attributes = [
                'method' => $order->shipping_method?->value,
                'carrier' => 'SuperFrete',
                'status' => ShipmentStatus::Posted->value,
                'tracking_code' => $trackingCode,
                'superfrete_order_id' => $superFreteId,
                'label_url' => $labelUrl,
                'price_cents' => (int) round(((float) ($label['price'] ?? 0)) * 100) ?: $order->shipping_cents,
                'deadline_days' => $order->shipping_deadline_days,
            ];

            if ($shipment) {
                $shipment->update($attributes);
            } else {
                $shipment = Shipment::create(['order_id' => $order->id] + $attributes);
            }

            $order->update([
                'status' => OrderStatus::Shipped->value,
                'tracking_code' => $trackingCode,
                'shipped_at' => now(),
            ]);

            OrderTimelineEntry::create([
                'order_id' => $order->id,
                'type' => TimelineEventType::StatusChanged->value,
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'from_status' => OrderStatus::ReadyToShip->value,
                'to_status' => OrderStatus::Shipped->value,
                'message' => 'Etiqueta SuperFrete emitida.'.($trackingCode ? " Rastreio: {$trackingCode}" : ''),
            ]);

            return $shipment;
        });
    }

    /**
     * Monta o corpo da emissão (POST /api/v0/cart) a partir do pedido.
     *
     * @return array<string,mixed>
     */
    private static function buildCartPayload(Order $order, int $service): array
    {
        $origin = SettingsService::shipping()['origin'] ?? [];
        $document = preg_replace('/\D/', '', (string) ($order->customer_cnpj ?: $order->customer_cpf));

        $productIds = $order->items->pluck('product_id')->filter()->unique()->all();
        $dimensions = Product::whereIn('id', $productIds)
            ->get(['id', 'weight_grams', 'length_cm', 'width_cm', 'height_cm'])
            ->keyBy('id');

        $weight = 0.0;
        $height = 0.0;
        $width = 12.0;
        $length = 17.0;
        $products = [];

        foreach ($order->items as $item) {
            $qty = max(1, (int) $item->qty);
            $product = $dimensions[$item->product_id] ?? null;

            $weight += (($product?->weight_grams ?? 300) / 1000) * $qty;
            $height += (float) ($product?->height_cm ?? 4) * $qty;
            $width = max($width, (float) ($product?->width_cm ?? 0));
            $length = max($length, (float) ($product?->length_cm ?? 0));

            $products[] = [
                'name' => $item->product_name,
                'quantity' => (string) $qty,
                'unitary_value' => (string) round($item->unit_price_cents / 100, 2),
            ];
        }

        return [
            'from' => [
                'name' => $origin['name'] ?? 'Guinnu Atacadão',
                'address' => $origin['address'] ?? '',
                'number' => (string) ($origin['number'] ?? ''),
                'complement' => (string) ($origin['complement'] ?? ''),
                'district' => $origin['district'] ?? 'NA',
                'city' => $origin['city'] ?? '',
                'state_abbr' => strtoupper($origin['state'] ?? ''),
                'postal_code' => preg_replace('/\D/', '', (string) ($origin['zipCode'] ?? '')),
            ],
            'to' => [
                'name' => $order->ship_recipient,
                'address' => $order->ship_street,
                'number' => (string) ($order->ship_number ?? ''),
                'complement' => (string) ($order->ship_complement ?? ''),
                'district' => $order->ship_district ?: 'NA',
                'city' => $order->ship_city,
                'state_abbr' => strtoupper((string) $order->ship_state),
                'postal_code' => preg_replace('/\D/', '', (string) $order->ship_zip_code),
                'email' => $order->customer_email,
                'phone' => preg_replace('/\D/', '', (string) $order->customer_phone),
                'document' => $document,
            ],
            'service' => $service,
            'products' => $products,
            'volumes' => [
                'height' => max($height, 1),
                'width' => $width,
                'length' => $length,
                'weight' => round(max($weight, 0.3), 3),
            ],
            'options' => [
                'insurance_value' => round($order->subtotal_cents / 100, 2),
                'receipt' => false,
                'own_hand' => false,
                'non_commercial' => true,
            ],
            'platform' => 'Guinnu Atacadao',
        ];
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

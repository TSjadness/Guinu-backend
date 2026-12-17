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
    /** Valor segurado mínimo exigido pela SuperFrete (R$). */
    private const MIN_INSURANCE_VALUE = 27.0;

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
                ]);
            } else {
                $shipment = Shipment::create([
                    'order_id' => $order->id,
                    'method' => $order->shipping_method?->value ?? 'pac',
                    'carrier' => 'Correios',
                    'tracking_code' => $trackingCode,
                    'status' => ShipmentStatus::Posted->value,
                    'price_cents' => $order->shipping_cents,
                    'deadline_days' => $order->shipping_deadline_days ?? 0,
                ]);
            }

            $order->forceFill([
                'status' => OrderStatus::Shipped->value,
                'shipped_at' => now(),
            ])->save();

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

    /**
     * Emite a etiqueta de um pedido na transportadora ativa (cria → paga → rastreia
     * → imprime) e despacha o pedido. Usa a origem configurada em Settings::shipping.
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

        $carrier = CarrierManager::active();
        if ($carrier === null) {
            throw DomainException::businessRule('Nenhuma transportadora configurada para emissão de etiquetas.');
        }

        $service = $carrier->serviceId($order->shipping_method?->value);
        if ($service === null) {
            throw DomainException::businessRule('Método de envio do pedido não é compatível com a emissão automática.');
        }

        // 1. Cria a etiqueta (status pending).
        $label = $carrier->createLabel(static::buildLabelRequest($order, $service));
        $carrierOrderId = $label['id'];

        // 2. Paga (e gera, quando a transportadora exigir) a etiqueta.
        $purchase = $carrier->purchaseLabels([$carrierOrderId]);

        if (($purchase['success'] ?? false) !== true) {
            throw DomainException::businessRule(
                'Pagamento da etiqueta não confirmado. Verifique o saldo da carteira.',
            );
        }

        // 3. Dados da compra confirmada. O rastreio pode vir vazio até a transportadora
        //    atribuir; nesse caso cai para a consulta por etiqueta.
        $purchased = $purchase['orders'][0] ?? [];
        $trackingCode = ($purchased['tracking'] ?? null) ?: $carrier->orderTracking($carrierOrderId);
        $labelUrl = ($purchased['labelUrl'] ?? null) ?: $carrier->printTags([$carrierOrderId]);

        return DB::transaction(function () use ($order, $actor, $carrier, $carrierOrderId, $trackingCode, $labelUrl, $label) {
            $shipment = Shipment::where('order_id', $order->id)->first();
            $attributes = [
                'method' => $order->shipping_method?->value,
                'carrier' => $carrier->label(),
                'status' => ShipmentStatus::Posted->value,
                'tracking_code' => $trackingCode,
                // `superfrete_order_id` guarda o id da etiqueta na transportadora ativa (qualquer carrier).
                'superfrete_order_id' => $carrierOrderId,
                'label_url' => $labelUrl,
                'price_cents' => (int) round($label['price'] * 100) ?: $order->shipping_cents,
                'deadline_days' => $order->shipping_deadline_days ?? 0,
            ];

            if ($shipment) {
                $shipment->update($attributes);
            } else {
                $shipment = Shipment::create(['order_id' => $order->id] + $attributes);
            }

            $order->forceFill([
                'status' => OrderStatus::Shipped->value,
                'tracking_code' => $trackingCode,
                'shipped_at' => now(),
            ])->save();

            OrderTimelineEntry::create([
                'order_id' => $order->id,
                'type' => TimelineEventType::StatusChanged->value,
                'actor_id' => $actor->id,
                'actor_name' => $actor->name,
                'from_status' => OrderStatus::ReadyToShip->value,
                'to_status' => OrderStatus::Shipped->value,
                'message' => "Etiqueta {$carrier->label()} emitida.".($trackingCode ? " Rastreio: {$trackingCode}" : ''),
            ]);

            return $shipment;
        });
    }

    /**
     * Monta o corpo normalizado da emissão a partir do pedido. Cada driver adapta
     * essa forma para o payload da sua API.
     *
     * @return array<string,mixed>
     */
    private static function buildLabelRequest(Order $order, int $service): array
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
                'number' => (string) ($origin['number'] ?: 'S/N'),
                'complement' => (string) ($origin['complement'] ?? ''),
                'district' => $origin['district'] ?? 'NA',
                'city' => $origin['city'] ?? '',
                'state_abbr' => strtoupper($origin['state'] ?? ''),
                'postal_code' => preg_replace('/\D/', '', (string) ($origin['zipCode'] ?? '')),
            ],
            'to' => [
                'name' => $order->ship_recipient,
                'address' => $order->ship_street,
                'number' => (string) ($order->ship_number ?: 'S/N'),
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
                'insurance_value' => round(max($order->total_cents / 100, self::MIN_INSURANCE_VALUE), 2),
                'receipt' => false,
                'own_hand' => false,
                'non_commercial' => true,
            ],
            'platform' => 'Guinnu Atacadao',
        ];
    }

    /**
     * Emite etiquetas em lote: cria cada etiqueta, paga todas num único checkout
     * (um só débito na carteira) e despacha os pedidos. Pedidos inválidos (fora
     * de "pronto para envio" ou com método incompatível) são ignorados e
     * reportados. Se o checkout falhar, nada é despachado.
     *
     * @param  list<string>  $orderIds
     * @return array{shipped: list<array{orderId:string,orderNumber:string,trackingCode:?string,labelUrl:?string}>, failed: list<array{orderId:string,reason:string}>, labelUrl: ?string}
     */
    public static function emitLabelsBulk(array $orderIds, User $actor): array
    {
        $ids = array_values(array_unique($orderIds));
        $orders = Order::with('items')->whereIn('id', $ids)->get();

        $failed = [];

        $carrier = CarrierManager::active();
        if ($carrier === null) {
            throw DomainException::businessRule('Nenhuma transportadora configurada para emissão de etiquetas.');
        }

        /** @var array<string,array{order:Order,price:float}> $created indexado pelo id da etiqueta */
        $created = [];

        foreach ($ids as $id) {
            if (! $orders->firstWhere('id', $id)) {
                $failed[] = ['orderId' => $id, 'reason' => 'Pedido não encontrado.'];
            }
        }

        foreach ($orders as $order) {
            $service = $carrier->serviceId($order->shipping_method?->value);

            if ($order->status !== OrderStatus::ReadyToShip) {
                $failed[] = ['orderId' => $order->id, 'reason' => 'Pedido não está pronto para envio.'];

                continue;
            }

            if ($service === null) {
                $failed[] = ['orderId' => $order->id, 'reason' => 'Método de envio incompatível com a emissão automática.'];

                continue;
            }

            try {
                $label = $carrier->createLabel(self::buildLabelRequest($order, $service));
                $created[$label['id']] = ['order' => $order, 'price' => $label['price']];
            } catch (\Throwable $e) {
                $failed[] = ['orderId' => $order->id, 'reason' => $e->getMessage()];
            }
        }

        if (empty($created)) {
            return ['shipped' => [], 'failed' => $failed, 'labelUrl' => null];
        }

        $carrierOrderIds = array_keys($created);

        // Paga (e gera) todas as etiquetas de uma vez.
        $purchase = $carrier->purchaseLabels($carrierOrderIds);

        if (($purchase['success'] ?? false) !== true) {
            throw DomainException::businessRule(
                'Pagamento das etiquetas não confirmado. Verifique o saldo da carteira.',
            );
        }

        // Resolve rastreio e PDF por etiqueta a partir da resposta da compra.
        // O rastreio que faltar chega depois pelo webhook.
        $resolved = [];
        foreach ($purchase['orders'] ?? [] as $po) {
            if (isset($po['id'])) {
                $resolved[$po['id']] = [
                    'tracking' => $po['tracking'] ?? null,
                    'labelUrl' => $po['labelUrl'] ?? null,
                ];
            }
        }

        // PDF único com todas as etiquetas (impressão em massa).
        $combinedUrl = $carrier->printTags($carrierOrderIds) ?: null;

        $shipped = DB::transaction(function () use ($created, $resolved, $combinedUrl, $actor, $carrier) {
            $out = [];

            foreach ($created as $carrierOrderId => $info) {
                $order = $info['order'];
                $tracking = $resolved[$carrierOrderId]['tracking'] ?? null;
                $labelUrl = ($resolved[$carrierOrderId]['labelUrl'] ?? null) ?: $combinedUrl;

                $attributes = [
                    'method' => $order->shipping_method?->value,
                    'carrier' => $carrier->label(),
                    'status' => ShipmentStatus::Posted->value,
                    'tracking_code' => $tracking,
                    'superfrete_order_id' => $carrierOrderId,
                    'label_url' => $labelUrl,
                    'price_cents' => (int) round($info['price'] * 100) ?: $order->shipping_cents,
                    'deadline_days' => $order->shipping_deadline_days ?? 0,
                ];

                $shipment = Shipment::where('order_id', $order->id)->first();
                if ($shipment) {
                    $shipment->update($attributes);
                } else {
                    Shipment::create(['order_id' => $order->id] + $attributes);
                }

                $order->forceFill([
                    'status' => OrderStatus::Shipped->value,
                    'tracking_code' => $tracking,
                    'shipped_at' => now(),
                ])->save();

                OrderTimelineEntry::create([
                    'order_id' => $order->id,
                    'type' => TimelineEventType::StatusChanged->value,
                    'actor_id' => $actor->id,
                    'actor_name' => $actor->name,
                    'from_status' => OrderStatus::ReadyToShip->value,
                    'to_status' => OrderStatus::Shipped->value,
                    'message' => "Etiqueta {$carrier->label()} emitida em lote.".($tracking ? " Rastreio: {$tracking}" : ''),
                ]);

                $out[] = [
                    'orderId' => $order->id,
                    'orderNumber' => $order->number,
                    'trackingCode' => $tracking,
                    'labelUrl' => $labelUrl,
                ];
            }

            return $out;
        });

        return ['shipped' => $shipped, 'failed' => $failed, 'labelUrl' => $combinedUrl];
    }

    /**
     * Gera um único PDF com as etiquetas das remessas informadas (impressão em
     * massa). Ignora remessas sem etiqueta emitida; exige uma só transportadora.
     *
     * @param  list<string>  $shipmentIds
     */
    public static function printLabelsBulk(array $shipmentIds): string
    {
        $shipments = Shipment::whereIn('id', array_values(array_unique($shipmentIds)))
            ->whereNotNull('superfrete_order_id')
            ->get();

        if ($shipments->isEmpty()) {
            throw DomainException::validation('Nenhuma remessa selecionada tem etiqueta emitida.');
        }

        if ($shipments->pluck('carrier')->unique()->count() > 1) {
            throw DomainException::validation('Selecione remessas de uma única transportadora para imprimir em massa.');
        }

        $carrier = CarrierManager::driver(CarrierManager::keyForLabel($shipments->first()->carrier));

        $url = $carrier->printTags($shipments->pluck('superfrete_order_id')->all());

        if (! $url) {
            throw DomainException::businessRule('Não foi possível gerar o PDF das etiquetas.');
        }

        return $url;
    }

    /**
     * Gera (ou regenera) o link do PDF da etiqueta de uma remessa já emitida.
     * Atualiza o `label_url` armazenado e, se o rastreio ainda não havia sido
     * atribuído, tenta buscá-lo. Serve para reimpressão.
     */
    public static function reprintLabel(string $shipmentId, User $actor): Shipment
    {
        $shipment = Shipment::find($shipmentId);
        if (! $shipment) {
            throw DomainException::notFound('Remessa não encontrada.');
        }

        if (empty($shipment->superfrete_order_id)) {
            throw DomainException::businessRule('Esta remessa não tem etiqueta para imprimir.');
        }

        $carrier = CarrierManager::driver(CarrierManager::keyForLabel($shipment->carrier));

        $labelUrl = $carrier->printTags([$shipment->superfrete_order_id]);
        $trackingCode = $shipment->tracking_code
            ?: $carrier->orderTracking($shipment->superfrete_order_id);

        $shipment->update(array_filter([
            'label_url' => $labelUrl ?: $shipment->label_url,
            'tracking_code' => $trackingCode,
        ], fn ($value) => $value !== null));

        if ($trackingCode && $shipment->order && ! $shipment->order->tracking_code) {
            $shipment->order->update(['tracking_code' => $trackingCode]);
        }

        return $shipment;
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

            $description = static::stepDescription($step);
            if ($note !== null && trim($note) !== '') {
                $description .= ' '.trim($note);
            }

            ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'at' => now(),
                'status' => $statusMap[$step],
                'description' => $description,
                'location' => null,
            ]);

            if ($step === 'delivered' && $shipment->order) {
                $order = $shipment->order;
                if ($order->status === OrderStatus::Shipped) {
                    $order->forceFill([
                        'status' => OrderStatus::Delivered->value,
                        'delivered_at' => now(),
                    ])->save();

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

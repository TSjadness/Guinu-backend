<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Shipment;
use App\Services\Shipping\ShipmentService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeliveryController extends Controller
{
    /** Listar remessas em andamento e pedidos prontos para enviar (sem remessa). */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Shipping, PermissionAction::View);

        $shipments = Shipment::with(['order', 'events'])
            ->orderByDesc('created_at')
            ->get();

        $data = $shipments->map(fn ($s) => [
            'id' => $s->id,
            'shipmentId' => $s->id,
            'orderId' => $s->order_id,
            'orderNumber' => $s->order?->number,
            'customerName' => $s->order?->ship_recipient ?: $s->order?->customer_name,
            'city' => $s->order?->ship_city,
            'state' => $s->order?->ship_state,
            'method' => $s->method ?? $s->order?->shipping_method?->value,
            'carrier' => $s->carrier,
            'trackingCode' => $s->tracking_code,
            'labelUrl' => $s->label_url,
            'superFreteId' => $s->superfrete_order_id,
            'status' => $s->status?->value,
            'priceCents' => $s->price_cents,
            'deadlineDays' => $s->deadline_days,
            'shippedAt' => $s->order?->shipped_at?->toISOString(),
            'createdAt' => $s->created_at?->toISOString(),
            'events' => $s->events->map(fn ($e) => [
                'at' => $e->at,
                'status' => $e->status,
                'description' => $e->description,
                'location' => $e->location,
            ])->values()->all(),
        ])->values()->all();

        // Pedidos prontos para envio que ainda não têm remessa (linha "Para enviar").
        $shippedOrderIds = $shipments->pluck('order_id')->all();
        $toShip = Order::where('status', OrderStatus::ReadyToShip->value)
            ->when($shippedOrderIds, fn ($q) => $q->whereNotIn('id', $shippedOrderIds))
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn ($o) => [
                'id' => "order:{$o->id}",
                'shipmentId' => null,
                'orderId' => $o->id,
                'orderNumber' => $o->number,
                'customerName' => $o->ship_recipient ?: $o->customer_name,
                'city' => $o->ship_city,
                'state' => $o->ship_state,
                'method' => $o->shipping_method?->value,
                'carrier' => $o->shipping_method?->value === 'pickup' ? 'Retirada' : 'Correios',
                'trackingCode' => null,
                'labelUrl' => null,
                'superFreteId' => null,
                'status' => 'to_ship',
                'priceCents' => $o->shipping_cents,
                'deadlineDays' => $o->shipping_deadline_days,
                'shippedAt' => null,
                'createdAt' => $o->updated_at?->toISOString(),
                'events' => [],
            ])
            ->values()
            ->all();

        return response()->json(['data' => array_merge($data, $toShip)]);
    }

    /** Marcar pedidos como despachados e criar remessas. */
    public function ship(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Shipping, PermissionAction::Edit);

        $request->validate([
            'orderId' => ['required', 'string'],
            'trackingCode' => ['nullable', 'string'],
        ]);

        // Sem código de rastreio → emite a etiqueta na SuperFrete automaticamente.
        $shipment = $request->filled('trackingCode')
            ? ShipmentService::shipOrder(
                $request->input('orderId'),
                $request->input('trackingCode'),
                $request->user(),
            )
            : ShipmentService::emitLabel(
                $request->input('orderId'),
                $request->user(),
            );

        return response()->json(['data' => [
            'id' => $shipment->id,
            'orderId' => $shipment->order_id,
            'trackingCode' => $shipment->tracking_code,
            'labelUrl' => $shipment->label_url,
            'status' => $shipment->status?->value,
        ]], 201);
    }

    /** Emitir etiquetas e despachar vários pedidos de uma vez (SuperFrete). */
    public function shipBulk(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Shipping, PermissionAction::Edit);

        $validated = $request->validate([
            'orderIds' => ['required', 'array', 'min:1'],
            'orderIds.*' => ['string'],
        ]);

        // Lote emite uma etiqueta por pedido na SuperFrete (N chamadas HTTP
        // sequenciais); ultrapassa o limite padrão de 30s com muitos pedidos.
        set_time_limit(0);

        $result = ShipmentService::emitLabelsBulk($validated['orderIds'], $request->user());

        return response()->json(['data' => $result], 201);
    }

    /** Gerar um PDF único com as etiquetas de várias remessas (impressão em massa). */
    public function labelsBulk(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Shipping, PermissionAction::Edit);

        $validated = $request->validate([
            'shipmentIds' => ['required', 'array', 'min:1'],
            'shipmentIds.*' => ['string'],
        ]);

        $labelUrl = ShipmentService::printLabelsBulk($validated['shipmentIds']);

        return response()->json(['data' => ['labelUrl' => $labelUrl]]);
    }
}

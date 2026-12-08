<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Shipping\ShipmentService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeliveryController extends Controller
{
    /** Listar pedidos aguardando despacho. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Shipping, PermissionAction::View);

        $deliveries = ShipmentService::listDeliveries();

        $data = $deliveries->map(fn ($s) => [
            'shipmentId' => $s->id,
            'orderId' => $s->order_id,
            'orderNumber' => $s->order?->number,
            'recipient' => $s->order?->ship_recipient,
            'city' => $s->order?->ship_city,
            'state' => $s->order?->ship_state,
            'carrier' => $s->carrier,
            'trackingCode' => $s->tracking_code,
            'status' => $s->status?->value,
            'method' => $s->order?->shipping_method?->value,
            'priceCents' => $s->price_cents,
            'shippedAt' => $s->shipped_at ?? null,
        ])->all();

        return response()->json(['data' => $data]);
    }

    /** Marcar pedidos como despachados e criar remessas. */
    public function ship(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Shipping, PermissionAction::Edit);

        $request->validate([
            'orderId' => ['required', 'string'],
            'trackingCode' => ['required', 'string'],
        ]);

        $shipment = ShipmentService::shipOrder(
            $request->input('orderId'),
            $request->input('trackingCode'),
            $request->user(),
        );

        return response()->json(['data' => [
            'id' => $shipment->id,
            'orderId' => $shipment->order_id,
            'trackingCode' => $shipment->tracking_code,
            'status' => $shipment->status?->value,
        ]], 201);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Shipping\ShipmentService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShipmentController extends Controller
{
    /** Avançar status de uma remessa. */
    public function advance(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Shipping, PermissionAction::Edit);

        $request->validate([
            'step' => ['required', 'string', 'in:in_transit,out_for_delivery,delivered'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $shipment = ShipmentService::advanceShipment(
            $id,
            $request->input('step'),
            $request->user(),
            $request->input('note'),
        );

        return response()->json(['data' => [
            'id' => $shipment->id,
            'status' => $shipment->status?->value,
            'orderId' => $shipment->order_id,
            'orderStatus' => $shipment->order?->status?->value,
        ]]);
    }

    /** Gerar/reimprimir o PDF da etiqueta SuperFrete de uma remessa. */
    public function label(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Shipping, PermissionAction::Edit);

        $shipment = ShipmentService::reprintLabel($id, $request->user());

        return response()->json(['data' => [
            'id' => $shipment->id,
            'labelUrl' => $shipment->label_url,
            'trackingCode' => $shipment->tracking_code,
        ]]);
    }

    /** Atualizar dados de rastreamento de uma remessa. */
    public function update(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Shipping, PermissionAction::Edit);

        $request->validate([
            'trackingCode' => ['required', 'string'],
        ]);

        $shipment = ShipmentService::updateTrackingCode($id, $request->input('trackingCode'));

        return response()->json(['data' => [
            'id' => $shipment->id,
            'trackingCode' => $shipment->tracking_code,
        ]]);
    }
}

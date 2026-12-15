<?php

namespace App\Http\Controllers\Shipping;

use App\Http\Controllers\Controller;
use App\Services\Shipping\CarrierManager;
use App\Services\Shipping\ShipmentWebhookService;
use App\Services\Shipping\ShippingSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recebe os webhooks de ciclo de vida das transportadoras.
 *
 * O driver da transportadora valida a assinatura sobre o corpo bruto e normaliza
 * o evento; um 401 sinaliza reenvio. Eventos que não interessam respondem 2xx.
 */
class ShippingWebhookController extends Controller
{
    public function __invoke(Request $request, string $carrier = 'superfrete'): JsonResponse
    {
        if (! in_array($carrier, ShippingSettingsService::CARRIERS, true)) {
            return response()->json(['message' => 'Transportadora desconhecida.'], 404);
        }

        $driver = CarrierManager::driver($carrier);

        if (! $driver->verifyWebhook($request->getContent(), $request)) {
            return response()->json(['message' => 'Assinatura inválida.'], 401);
        }

        $event = $driver->mapWebhookEvent(
            (string) $request->input('event'),
            (array) $request->input('data', []),
        );

        if ($event !== null) {
            ShipmentWebhookService::handle($event);
        }

        return response()->json(['message' => 'ok']);
    }
}

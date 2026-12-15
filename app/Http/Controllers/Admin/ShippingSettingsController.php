<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Services\Shipping\CarrierManager;
use App\Services\Shipping\ShippingSettingsService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Configuração de frete do admin: transportadora ativa, credenciais por
 * transportadora (token, webhook secret — gravados criptografados) e os campos
 * operacionais (origem, métodos, frete grátis).
 */
class ShippingSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Settings, PermissionAction::View);

        return response()->json(['data' => ShippingSettingsService::maskedView()]);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Settings, PermissionAction::Edit);

        $data = $request->validate([
            'carrier' => ['sometimes', 'string', 'in:superfrete,melhorenvio,demo,auto'],
            'handlingDays' => ['sometimes', 'integer', 'min:0', 'max:60'],
            'origin' => ['sometimes', 'array'],
            'methods' => ['sometimes', 'array'],
            'freeShipping' => ['sometimes', 'array'],
            'carriers' => ['sometimes', 'array'],
            'carriers.superfrete' => ['sometimes', 'array'],
            'carriers.melhorenvio' => ['sometimes', 'array'],
            'carriers.*.environment' => ['sometimes', 'string', 'in:sandbox,production'],
            'carriers.*.token' => ['sometimes', 'nullable', 'string', 'max:500'],
            'carriers.*.webhookSecret' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        ShippingSettingsService::save($data);

        return response()->json(['data' => ShippingSettingsService::maskedView()]);
    }

    /**
     * Testa a conexão com uma transportadora consultando o saldo da carteira.
     * Usa as credenciais enviadas no corpo (se houver) ou as já salvas.
     */
    public function test(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Settings, PermissionAction::Edit);

        $data = $request->validate([
            'carrier' => ['required', 'string', 'in:superfrete,melhorenvio'],
            'environment' => ['sometimes', 'string', 'in:sandbox,production'],
            'token' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $override = array_filter([
            'environment' => $data['environment'] ?? null,
            'token' => $data['token'] ?? null,
        ], fn ($value) => $value !== null);

        try {
            $balance = CarrierManager::driver($data['carrier'], $override ?: null)->balance();
        } catch (DomainException $e) {
            // Responde 200 com ok=false para a UI exibir o motivo (o cliente HTTP
            // do front trataria um 4xx como erro genérico e perderia a mensagem).
            return response()->json(['data' => ['ok' => false, 'message' => $e->getMessage()]]);
        }

        return response()->json(['data' => ['ok' => true, 'balance' => $balance]]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Services\Payment\MercadoPagoService;
use App\Services\Payment\PaymentSettingsService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Configuração de pagamento do admin: meios habilitados, parcelamento e as
 * credenciais do Mercado Pago (access token, public key, webhook secret —
 * secrets gravados criptografados e nunca devolvidos em texto).
 */
class PaymentSettingsController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Settings, PermissionAction::View);

        return response()->json(['data' => PaymentSettingsService::maskedView()]);
    }

    public function update(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Settings, PermissionAction::Edit);

        $data = $request->validate([
            'enabledMethods' => ['sometimes', 'array'],
            'enabledMethods.*' => ['string', 'in:pix,credit_card'],
            'pixDiscountPercent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'pixExpirationMinutes' => ['sometimes', 'integer', 'min:5', 'max:1440'],
            'cardReservationMinutes' => ['sometimes', 'integer', 'min:5', 'max:1440'],
            'maxInstallments' => ['sometimes', 'integer', 'min:1', 'max:24'],
            'interestFreeInstallments' => ['sometimes', 'integer', 'min:1', 'max:24'],
            'monthlyInterestPercent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'minInstallmentCents' => ['sometimes', 'integer', 'min:0'],
            'gateway' => ['sometimes', 'array'],
            'gateway.environment' => ['sometimes', 'string', 'in:sandbox,production'],
            'gateway.publicKey' => ['sometimes', 'nullable', 'string', 'max:255'],
            'gateway.accessToken' => ['sometimes', 'nullable', 'string', 'max:500'],
            'gateway.webhookSecret' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        PaymentSettingsService::save($data);

        return response()->json(['data' => PaymentSettingsService::maskedView()]);
    }

    /**
     * Testa a conexão com o Mercado Pago consultando os meios de pagamento.
     * Usa as credenciais enviadas no corpo (se houver) ou as já salvas.
     */
    public function test(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Settings, PermissionAction::Edit);

        $data = $request->validate([
            'environment' => ['sometimes', 'string', 'in:sandbox,production'],
            'accessToken' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $override = array_filter([
            'environment' => $data['environment'] ?? null,
            'accessToken' => $data['accessToken'] ?? null,
        ], fn ($value) => $value !== null);

        PaymentSettingsService::applyToConfig($override ?: null);

        try {
            MercadoPagoService::ping();
        } catch (DomainException $e) {
            // Responde 200 com ok=false para a UI exibir o motivo.
            return response()->json(['data' => ['ok' => false, 'message' => $e->getMessage()]]);
        }

        return response()->json(['data' => ['ok' => true]]);
    }
}

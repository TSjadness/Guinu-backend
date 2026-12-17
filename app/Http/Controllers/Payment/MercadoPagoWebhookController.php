<?php

namespace App\Http\Controllers\Payment;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentSettingsService;
use App\Services\Payment\PaymentWebhookService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recebe as notificações (webhook) de pagamento do Mercado Pago.
 *
 * A rota não usa autenticação por token: é fechada pela validação da assinatura
 * HMAC-SHA256 presente no header `x-signature`. Notificações que não interessam
 * (ou já resolvidas) respondem 200 mesmo assim, para o MP não reenviar.
 */
class MercadoPagoWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        PaymentSettingsService::applyToConfig();

        $paymentId = static::resolvePaymentId($request);

        if ($paymentId === null) {
            // Evento sem id de pagamento (ex.: merchant_order): nada a fazer.
            return response()->json(['message' => 'ok']);
        }

        if (! static::verifySignature($request, $paymentId)) {
            return response()->json(['message' => 'Assinatura inválida.'], 401);
        }

        PaymentWebhookService::handle($paymentId);

        return response()->json(['message' => 'ok']);
    }

    /**
     * Id do pagamento do Mercado Pago. Vem em `data.id` (corpo) ou `id`/`data.id`
     * na query, conforme o tipo de notificação.
     */
    private static function resolvePaymentId(Request $request): ?string
    {
        $type = $request->input('type', $request->query('type', $request->query('topic')));

        // Orders API notifica com `order`; mantém `payment` por compatibilidade.
        if ($type !== null && ! in_array($type, ['order', 'payment'], true)) {
            return null;
        }

        $id = $request->input('data.id')
            ?? $request->query('data_id')
            ?? $request->query('id');

        return $id !== null ? (string) $id : null;
    }

    /**
     * Valida a assinatura do webhook conforme a documentação do Mercado Pago:
     * manifesto `id:<data.id>;request-id:<x-request-id>;ts:<ts>;` → HMAC-SHA256
     * com o webhook secret, comparado (timing-safe) ao `v1` do header x-signature.
     *
     * Sem webhook secret configurado, a validação é pulada apenas fora de
     * produção; em produção, ausência de secret rejeita a requisição (401).
     */
    private static function verifySignature(Request $request, string $dataId): bool
    {
        $secret = config('services.mercadopago.webhook_secret');

        if (empty($secret)) {
            // Fail-closed em produção: sem secret, não há como validar a origem.
            // Fora de produção (dev/sandbox) libera para facilitar testes locais.
            return ! app()->isProduction();
        }

        $signature = $request->header('x-signature', '');
        $requestId = $request->header('x-request-id', '');

        $parts = [];
        foreach (explode(',', $signature) as $segment) {
            $pair = explode('=', trim($segment), 2);
            if (count($pair) === 2) {
                $parts[trim($pair[0])] = trim($pair[1]);
            }
        }

        $ts = $parts['ts'] ?? null;
        $hash = $parts['v1'] ?? null;

        if ($ts === null || $hash === null) {
            return false;
        }

        $manifest = "id:{$dataId};request-id:{$requestId};ts:{$ts};";
        $expected = hash_hmac('sha256', $manifest, $secret);

        return hash_equals($expected, $hash);
    }
}

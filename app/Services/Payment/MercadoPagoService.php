<?php

namespace App\Services\Payment;

use App\Exceptions\DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP para a Orders API do Mercado Pago (criação e consulta de pedidos
 * de pagamento). Usa `/v1/orders` — a API atual recomendada pelo Mercado Pago,
 * que funciona no sandbox com as credenciais de teste do aplicativo.
 *
 * Documentação: https://www.mercadopago.com.br/developers/pt/reference/orders
 */
class MercadoPagoService
{
    /**
     * Cria um pedido de pagamento (PIX ou cartão).
     *
     * @param  array<string,mixed>  $payload  Corpo completo da Orders API.
     * @param  string  $idempotencyKey  Evita cobrança duplicada em reenvios.
     * @return array<string,mixed>
     */
    public static function createOrder(array $payload, string $idempotencyKey): array
    {
        $response = static::client()
            ->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->post('/v1/orders', $payload);

        return static::handle($response)->json() ?? [];
    }

    /**
     * Consulta um pedido pelo id do Mercado Pago (ORD...).
     *
     * @return array<string,mixed>
     */
    public static function getOrder(string $id): array
    {
        $response = static::client()->get("/v1/orders/{$id}");

        return static::handle($response)->json() ?? [];
    }

    /**
     * Estorna (total) um pedido aprovado.
     *
     * @return array<string,mixed>
     */
    public static function refundOrder(string $id): array
    {
        $response = static::client()
            ->withHeaders(['X-Idempotency-Key' => "refund:{$id}"])
            ->post("/v1/orders/{$id}/refund", []);

        return static::handle($response)->json() ?? [];
    }

    /**
     * Valida as credenciais consultando os meios de pagamento da conta.
     * Usado pelo teste de conexão no admin.
     *
     * @return array<string,mixed>
     */
    public static function ping(): array
    {
        $response = static::client()->get('/v1/payment_methods');

        return ['ok' => true, 'count' => count(static::handle($response)->json() ?? [])];
    }

    /**
     * Client HTTP pré-configurado com o access token do Mercado Pago.
     */
    private static function client(): PendingRequest
    {
        $config = config('services.mercadopago');

        if (empty($config['access_token'])) {
            throw DomainException::businessRule('Credenciais do Mercado Pago não configuradas.');
        }

        return Http::baseUrl(rtrim($config['base_url'], '/'))
            ->withToken($config['access_token'])
            ->acceptJson()
            ->asJson()
            ->timeout($config['timeout'] ?? 20);
    }

    /**
     * Converte respostas de erro do Mercado Pago em DomainException.
     */
    private static function handle(Response $response): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $message = static::extractMessage($response);

        throw match ($response->status()) {
            401 => DomainException::unauthenticated($message ?? 'Access token do Mercado Pago inválido.'),
            403 => DomainException::forbidden($message ?? 'Acesso negado pelo Mercado Pago.'),
            404 => DomainException::notFound($message ?? 'Pedido não encontrado no Mercado Pago.'),
            400, 422 => DomainException::validation($message ?? 'Requisição inválida para o Mercado Pago.'),
            default => DomainException::businessRule(
                $message ?? 'Mercado Pago indisponível. Tente novamente mais tarde.',
            ),
        };
    }

    private static function extractMessage(Response $response): ?string
    {
        $body = $response->json();

        if (! is_array($body)) {
            return null;
        }

        $message = $body['message'] ?? $body['error'] ?? null;

        // A Orders API detalha os erros num array `errors` (ex.:
        // [{"code":"...","message":"..."}]) ou em `cause`.
        foreach (['errors', 'cause'] as $key) {
            if (isset($body[$key]) && is_array($body[$key])) {
                $details = [];
                array_walk_recursive($body[$key], function ($value, $k) use (&$details): void {
                    if (in_array($k, ['description', 'message', 'detail'], true) && is_scalar($value) && trim((string) $value) !== '') {
                        $details[] = (string) $value;
                    }
                });

                if ($details !== []) {
                    $message = implode(' ', array_unique($details));
                    break;
                }
            }
        }

        return $message;
    }
}

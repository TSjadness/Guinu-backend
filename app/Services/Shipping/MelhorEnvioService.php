<?php

namespace App\Services\Shipping;

use App\Exceptions\DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP para a API do Melhor Envio (cálculo e emissão de fretes).
 *
 * Autenticação por token pessoal (Bearer) gerado no painel Melhor Envio.
 * A API espelha a mesma origem da SuperFrete, mas sob `/api/v2/me/*` e com um
 * passo extra de `generate` entre o checkout e a impressão.
 *
 * Códigos de serviço (Correios): 1=PAC, 2=SEDEX.
 *
 * @see https://docs.melhorenvio.com.br
 */
class MelhorEnvioService
{
    /**
     * Cota preço e prazo de frete.
     *
     * O Melhor Envio aceita `volumes` (lista de pacotes pré-calculados) ou
     * `products`; usamos um único volume agregado pela origem da sacola.
     *
     * @param  array{weight:float,height:float,width:float,length:float}  $package
     * @param  array<string,mixed>  $options
     * @return list<array<string,mixed>> Uma entrada por serviço cotado.
     */
    public static function calculate(
        string $fromZip,
        string $toZip,
        array $package,
        string $services = '1,2',
        array $options = [],
    ): array {
        $response = static::client()->post('/api/v2/me/shipment/calculate', [
            'from' => ['postal_code' => static::digits($fromZip)],
            'to' => ['postal_code' => static::digits($toZip)],
            'services' => $services,
            'options' => $options,
            'volumes' => [[
                'width' => $package['width'],
                'height' => $package['height'],
                'length' => $package['length'],
                'weight' => $package['weight'],
            ]],
        ]);

        return static::handle($response)->json() ?? [];
    }

    /**
     * Adiciona uma etiqueta ao carrinho. Retorna o item com `id`.
     *
     * @param  array<string,mixed>  $payload  Corpo completo: service, from, to, products, volumes, options.
     * @return array<string,mixed>
     */
    public static function createLabel(array $payload): array
    {
        $response = static::client()->post('/api/v2/me/cart', $payload);

        return static::handle($response)->json() ?? [];
    }

    /**
     * Paga as etiquetas do carrinho debitando do saldo (checkout).
     *
     * @param  list<string>  $orderIds
     * @return array<string,mixed>
     */
    public static function checkout(array $orderIds): array
    {
        $response = static::client()->post('/api/v2/me/shipment/checkout', [
            'orders' => array_values($orderIds),
        ]);

        return static::handle($response)->json() ?? [];
    }

    /**
     * Gera as etiquetas junto à transportadora (passo exclusivo do Melhor Envio).
     * É aqui que o código de rastreio costuma ser atribuído.
     *
     * @param  list<string>  $orderIds
     * @return array<string,mixed>
     */
    public static function generate(array $orderIds): array
    {
        $response = static::client()->post('/api/v2/me/shipment/generate', [
            'orders' => array_values($orderIds),
        ]);

        return static::handle($response)->json() ?? [];
    }

    /**
     * Rastreio das etiquetas. Resposta indexada pelo id da etiqueta.
     *
     * @param  list<string>  $orderIds
     * @return array<string,mixed>
     */
    public static function tracking(array $orderIds): array
    {
        $response = static::client()->post('/api/v2/me/shipment/tracking', [
            'orders' => array_values($orderIds),
        ]);

        return static::handle($response)->json() ?? [];
    }

    /**
     * Gera o link do PDF da(s) etiqueta(s).
     *
     * @param  list<string>  $orderIds
     */
    public static function printTag(array $orderIds): string
    {
        $response = static::client()->post('/api/v2/me/shipment/print', [
            'mode' => 'public',
            'orders' => array_values($orderIds),
        ]);

        return static::handle($response)->json('url', '');
    }

    /**
     * Cancela uma etiqueta não postada. O valor volta para a carteira.
     *
     * @return array<string,mixed>
     */
    public static function cancel(string $orderId, string $description = 'Cancelado pelo usuário'): array
    {
        $response = static::client()->post('/api/v2/me/shipment/cancel', [
            'order' => [
                'id' => $orderId,
                // reason_id "2" é o código indicado pelo Melhor Envio para integrações.
                'reason_id' => '2',
                'description' => $description,
            ],
        ]);

        return static::handle($response)->json() ?? [];
    }

    /**
     * Saldo disponível na carteira (em reais).
     */
    public static function balance(): float
    {
        $response = static::client()->get('/api/v2/me/balance');

        return (float) (static::handle($response)->json('balance') ?? 0.0);
    }

    /**
     * Client HTTP pré-configurado com token e headers obrigatórios do Melhor Envio.
     */
    private static function client(): PendingRequest
    {
        $config = config('services.melhorenvio');

        if (empty($config['token'])) {
            throw DomainException::businessRule('Token do Melhor Envio não configurado.');
        }

        return Http::baseUrl(rtrim($config['base_url'], '/'))
            ->withToken($config['token'])
            ->withHeaders([
                'User-Agent' => $config['user_agent'],
                'Accept' => 'application/json',
            ])
            ->acceptJson()
            ->timeout($config['timeout'] ?? 20);
    }

    /**
     * Converte respostas de erro do Melhor Envio em DomainException.
     */
    private static function handle(Response $response): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $message = static::extractMessage($response);

        throw match ($response->status()) {
            401 => DomainException::unauthenticated($message ?? 'Token do Melhor Envio inválido.'),
            403 => DomainException::forbidden($message ?? 'Acesso negado pelo Melhor Envio.'),
            404 => DomainException::notFound($message ?? 'Pedido não encontrado no Melhor Envio.'),
            422, 400 => DomainException::validation($message ?? 'Requisição inválida para o Melhor Envio.'),
            default => DomainException::businessRule(
                $message ?? 'Melhor Envio indisponível. Tente novamente mais tarde.',
            ),
        };
    }

    private static function extractMessage(Response $response): ?string
    {
        $body = $response->json();

        if (! is_array($body)) {
            return null;
        }

        $message = $body['error'] ?? $body['message'] ?? null;

        // O Melhor Envio devolve os detalhes de validação num array `errors`
        // (ex.: {"to.postal_code": ["CEP inválido"]}). Sem isso a mensagem fica
        // genérica, inútil para diagnosticar.
        if (isset($body['errors']) && is_array($body['errors'])) {
            $details = [];
            array_walk_recursive($body['errors'], function ($value) use (&$details): void {
                if (is_scalar($value) && trim((string) $value) !== '') {
                    $details[] = (string) $value;
                }
            });

            if ($details !== []) {
                $detail = implode(' ', array_unique($details));
                $message = $message ? "{$message} {$detail}" : $detail;
            }
        }

        return $message;
    }

    private static function digits(string $value): string
    {
        return preg_replace('/\D/', '', $value);
    }
}

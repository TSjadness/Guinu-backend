<?php

namespace App\Services\Shipping;

use App\Exceptions\DomainException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP para a API SuperFrete (cálculo e emissão de fretes).
 *
 * Documentação: docs/SUPERFRETE_API.md
 *
 * Códigos de serviço: 1=PAC, 2=SEDEX, 17=Mini Envios, 3=Jadlog, 31=Loggi, 33=J&T.
 */
class SuperFreteService
{
    /**
     * Cota preço e prazo de frete.
     *
     * @param  array{weight:float,height:float,width:float,length:float}  $package  Dimensões da caixa (weight em kg, demais em cm).
     * @param  array<string,mixed>  $options  own_hand, receipt, insurance_value, use_insurance_value.
     * @return list<array<string,mixed>> Uma entrada por serviço cotado.
     */
    public static function calculate(
        string $fromZip,
        string $toZip,
        array $package,
        string $services = '1,2',
        array $options = [],
    ): array {
        $response = static::client()->post('/api/v0/calculator', [
            'from' => ['postal_code' => static::digits($fromZip)],
            'to' => ['postal_code' => static::digits($toZip)],
            'services' => $services,
            'options' => $options,
            'package' => $package,
        ]);

        return static::handle($response)->json() ?? [];
    }

    /**
     * Cria uma etiqueta (carrinho). Retorna com status "pending".
     *
     * @param  array<string,mixed>  $payload  Corpo completo: from, to, service, volumes, products, options, platform.
     * @return array{id:string,price:float,status:string}
     */
    public static function createLabel(array $payload): array
    {
        $payload['platform'] ??= 'Guinnu Atacadao';

        $response = static::client()->post('/api/v0/cart', $payload);

        return static::handle($response)->json() ?? [];
    }

    /**
     * Paga uma ou mais etiquetas debitando do saldo da carteira (checkout).
     *
     * Resposta: {success:bool, purchase:{status:"paid", orders:[{id,tracking,print:{url},...}]}}.
     *
     * @param  string|list<string>  $orderIds
     * @return array<string,mixed>
     */
    public static function payLabel(string|array $orderIds): array
    {
        $response = static::client()->post('/api/v0/checkout', [
            'orders' => array_values((array) $orderIds),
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
        $response = static::client()->post('/api/v0/tag/print', [
            'orders' => array_values($orderIds),
        ]);

        return static::handle($response)->json('url', '');
    }

    /**
     * Informações e rastreio de um pedido. `tracking` só existe a partir de "released".
     *
     * @return array<string,mixed>
     */
    public static function orderInfo(string $orderId): array
    {
        $response = static::client()->get("/api/v0/order/info/{$orderId}");

        return static::handle($response)->json() ?? [];
    }

    /**
     * Cancela uma etiqueta não postada. O valor é estornado para a carteira.
     *
     * @return array<string,mixed>
     */
    public static function cancel(string $orderId, string $description = 'Cancelado pelo usuário'): array
    {
        $response = static::client()->post('/api/v0/order/cancel', [
            'order' => [
                'id' => $orderId,
                'description' => $description,
            ],
        ]);

        return static::handle($response)->json() ?? [];
    }

    /**
     * Dados da conta autenticada, incluindo saldo e limites.
     *
     * @return array<string,mixed>
     */
    public static function user(): array
    {
        $response = static::client()->get('/api/v0/user');

        return static::handle($response)->json() ?? [];
    }

    /**
     * Saldo disponível na carteira (em reais).
     */
    public static function balance(): float
    {
        return (float) (static::user()['balance'] ?? 0.0);
    }

    /**
     * Client HTTP pré-configurado com token e headers obrigatórios da SuperFrete.
     */
    private static function client(): PendingRequest
    {
        $config = config('services.superfrete');

        if (empty($config['token'])) {
            throw DomainException::businessRule('Token da SuperFrete não configurado (SUPERFRETE_TOKEN).');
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
     * Converte respostas de erro da SuperFrete em DomainException.
     */
    private static function handle(Response $response): Response
    {
        if ($response->successful()) {
            return $response;
        }

        $message = static::extractMessage($response);

        throw match ($response->status()) {
            401 => DomainException::unauthenticated($message ?? 'Token da SuperFrete inválido.'),
            403 => DomainException::forbidden($message ?? 'Acesso negado pela SuperFrete.'),
            404 => DomainException::notFound($message ?? 'Pedido não encontrado na SuperFrete.'),
            422, 400 => DomainException::validation($message ?? 'Requisição inválida para a SuperFrete.'),
            default => DomainException::businessRule(
                $message ?? 'SuperFrete indisponível. Tente novamente mais tarde.',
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

        // A SuperFrete devolve os detalhes de validação num array `errors`
        // (ex.: {"to.document": ["CPF inválido"]}). Sem isso a mensagem fica
        // genérica ("Ocorreu um ou mais erros."), inútil para diagnosticar.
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

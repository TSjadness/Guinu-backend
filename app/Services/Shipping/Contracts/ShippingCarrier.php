<?php

namespace App\Services\Shipping\Contracts;

use App\Enums\ShipmentStatus;
use App\Services\Shipping\ShipmentService;
use App\Services\Shipping\ShippingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Transportadora de frete (cotação, emissão de etiqueta e webhook).
 *
 * Cada driver adapta a API da sua transportadora para estas formas
 * normalizadas, deixando {@see ShippingService} e
 * {@see ShipmentService} agnósticos à empresa escolhida.
 */
interface ShippingCarrier
{
    /** Chave interna da transportadora: `superfrete` | `melhorenvio`. */
    public function key(): string;

    /** Rótulo humano gravado em `shipments.carrier` (ex.: `SuperFrete`). */
    public function label(): string;

    /**
     * Cota preço e prazo.
     *
     * @param  array{weight:float,height:float,width:float,length:float}  $package
     * @param  list<int>  $serviceIds
     * @param  array<string,mixed>  $options
     * @return list<array{serviceId:int,method:?string,price:float,deliveryTime:int,carrier:string,error:bool}>
     */
    public function calculate(string $fromZip, string $toZip, array $package, array $serviceIds, array $options = []): array;

    /**
     * Cria uma etiqueta a partir de um pedido normalizado.
     *
     * @param  array<string,mixed>  $request  Chaves: from, to, products, volumes, options, service.
     * @return array{id:string,price:float}
     */
    public function createLabel(array $request): array;

    /**
     * Paga (e gera, quando a transportadora exigir) as etiquetas informadas.
     *
     * @param  list<string>  $ids
     * @return array{success:bool,orders:list<array{id:string,tracking:?string,labelUrl:?string}>}
     */
    public function purchaseLabels(array $ids): array;

    /**
     * Gera (ou regenera) o PDF das etiquetas.
     *
     * @param  list<string>  $ids
     */
    public function printTags(array $ids): string;

    /** Rastreio de uma etiqueta, quando já atribuído pela transportadora. */
    public function orderTracking(string $id): ?string;

    /**
     * Cancela uma etiqueta não postada.
     *
     * @return array<string,mixed>
     */
    public function cancel(string $id, string $description = 'Cancelado pelo usuário'): array;

    /** Saldo disponível na carteira (em reais). Usado para testar a conexão. */
    public function balance(): float;

    /** Código de serviço da transportadora para um método interno (`pac`/`sedex`). */
    public function serviceId(string $method): ?int;

    /** Método interno a partir do código de serviço da transportadora. */
    public function methodByServiceId(int $id): ?string;

    /** Valida a assinatura do webhook sobre o corpo bruto da requisição. */
    public function verifyWebhook(string $rawBody, Request $request): bool;

    /**
     * Normaliza um evento de webhook. Retorna `null` quando o evento não interessa.
     *
     * @param  array<string,mixed>  $data  Bloco `data` do payload.
     * @return array{carrierOrderId:string,status:ShipmentStatus,description:string,tracking:?string,at:CarbonImmutable,orderSync:?string}|null
     */
    public function mapWebhookEvent(string $event, array $data): ?array;
}

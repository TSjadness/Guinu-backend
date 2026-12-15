<?php

namespace App\Services\Shipping\Carriers;

use App\Enums\ShipmentStatus;
use App\Services\Shipping\Contracts\ShippingCarrier;
use App\Services\Shipping\MelhorEnvioService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Driver do Melhor Envio. Envolve o cliente HTTP {@see MelhorEnvioService}
 * (que lê `config('services.melhorenvio')`) e normaliza as respostas para o
 * mesmo contrato da SuperFrete.
 *
 * @see https://docs.melhorenvio.com.br
 */
class MelhorEnvioCarrier implements ShippingCarrier
{
    /** Método interno → código de serviço do Melhor Envio (Correios). */
    private const SERVICE_IDS = [
        'pac' => 1,
        'sedex' => 2,
    ];

    /** Código de serviço do Melhor Envio → método interno. */
    private const METHOD_BY_ID = [
        1 => 'pac',
        2 => 'sedex',
    ];

    /** Evento Melhor Envio → status interno da remessa. `order.cancelled` à parte. */
    private const EVENT_STATUS = [
        'order.created' => ShipmentStatus::LabelCreated,
        'order.paid' => ShipmentStatus::LabelCreated,
        'order.generated' => ShipmentStatus::LabelCreated,
        'order.posted' => ShipmentStatus::Posted,
        'order.delivered' => ShipmentStatus::Delivered,
    ];

    private const DESCRIPTION = [
        'order.created' => 'Etiqueta criada, aguardando pagamento.',
        'order.paid' => 'Etiqueta paga.',
        'order.generated' => 'Etiqueta gerada pela transportadora.',
        'order.posted' => 'Objeto postado.',
        'order.delivered' => 'Objeto entregue ao destinatário.',
        'order.cancelled' => 'Etiqueta cancelada na transportadora.',
    ];

    private const TIMESTAMP_FIELD = [
        'order.created' => 'created_at',
        'order.paid' => 'paid_at',
        'order.generated' => 'generated_at',
        'order.posted' => 'posted_at',
        'order.delivered' => 'delivered_at',
        'order.cancelled' => 'canceled_at',
    ];

    public function key(): string
    {
        return 'melhorenvio';
    }

    public function label(): string
    {
        return 'Melhor Envio';
    }

    public function calculate(string $fromZip, string $toZip, array $package, array $serviceIds, array $options = []): array
    {
        $quotes = MelhorEnvioService::calculate(
            fromZip: $fromZip,
            toZip: $toZip,
            package: $package,
            services: implode(',', $serviceIds),
            options: $options,
        );

        $out = [];

        foreach ($quotes as $quote) {
            $id = (int) ($quote['id'] ?? 0);

            $out[] = [
                'serviceId' => $id,
                'method' => self::METHOD_BY_ID[$id] ?? null,
                'price' => (float) ($quote['price'] ?? 0),
                'deliveryTime' => (int) ($quote['delivery_time'] ?? 0),
                'carrier' => $quote['company']['name'] ?? 'Correios',
                'error' => isset($quote['error']) && $quote['error'] !== null && $quote['error'] !== '',
            ];
        }

        return $out;
    }

    public function createLabel(array $request): array
    {
        $volumes = $request['volumes'] ?? [];

        $label = MelhorEnvioService::createLabel([
            'service' => $request['service'] ?? null,
            'from' => ['country_id' => 'BR'] + ($request['from'] ?? []),
            'to' => ['country_id' => 'BR'] + ($request['to'] ?? []),
            'products' => $request['products'] ?? [],
            // Melhor Envio espera uma lista de volumes; a SuperFrete usa um objeto.
            'volumes' => array_is_list($volumes) ? $volumes : [$volumes],
            'options' => ($request['options'] ?? []) + ['platform' => 'Guinnu Atacadao'],
        ]);

        return [
            'id' => (string) ($label['id'] ?? ''),
            'price' => (float) ($label['price'] ?? 0),
        ];
    }

    public function purchaseLabels(array $ids): array
    {
        $ids = array_values($ids);

        // Checkout (paga) debitando a carteira. A compra só está confirmada
        // quando o status vem "paid".
        $checkout = MelhorEnvioService::checkout($ids);

        if (($checkout['purchase']['status'] ?? null) !== 'paid') {
            return ['success' => false, 'orders' => []];
        }

        // Gera a etiqueta junto à transportadora (passo exclusivo do Melhor Envio).
        MelhorEnvioService::generate($ids);

        $tracking = MelhorEnvioService::tracking($ids);

        $orders = [];
        foreach ($ids as $id) {
            $orders[] = [
                'id' => $id,
                'tracking' => ($tracking[$id]['tracking'] ?? '') ?: null,
                'labelUrl' => null,
            ];
        }

        return ['success' => true, 'orders' => $orders];
    }

    public function printTags(array $ids): string
    {
        return MelhorEnvioService::printTag($ids);
    }

    public function orderTracking(string $id): ?string
    {
        $tracking = MelhorEnvioService::tracking([$id]);

        return ($tracking[$id]['tracking'] ?? '') ?: null;
    }

    public function cancel(string $id, string $description = 'Cancelado pelo usuário'): array
    {
        return MelhorEnvioService::cancel($id, $description);
    }

    public function balance(): float
    {
        return MelhorEnvioService::balance();
    }

    public function serviceId(string $method): ?int
    {
        return self::SERVICE_IDS[$method] ?? null;
    }

    public function methodByServiceId(int $id): ?string
    {
        return self::METHOD_BY_ID[$id] ?? null;
    }

    public function verifyWebhook(string $rawBody, Request $request): bool
    {
        $secret = config('services.melhorenvio.webhook_secret');
        $signature = $request->header('X-ME-Signature');

        if (empty($secret) || ! is_string($signature)) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), $signature);
    }

    public function mapWebhookEvent(string $event, array $data): ?array
    {
        $carrierOrderId = $data['order_id'] ?? $data['id'] ?? null;

        if (! $carrierOrderId || ! array_key_exists($event, self::DESCRIPTION)) {
            return null;
        }

        $status = $event === 'order.cancelled'
            ? ShipmentStatus::Returned
            : (self::EVENT_STATUS[$event] ?? ShipmentStatus::Pending);

        return [
            'carrierOrderId' => (string) $carrierOrderId,
            'status' => $status,
            'description' => self::DESCRIPTION[$event],
            'tracking' => ($data['tracking'] ?? '') ?: null,
            'at' => $this->eventTime($event, $data),
            'orderSync' => match ($event) {
                'order.posted' => 'posted',
                'order.delivered' => 'delivered',
                default => null,
            },
        ];
    }

    /**
     * @param  array<string,mixed>  $data
     */
    private function eventTime(string $event, array $data): CarbonImmutable
    {
        $raw = $data[self::TIMESTAMP_FIELD[$event] ?? ''] ?? null;

        if (is_string($raw) && $raw !== '') {
            try {
                return CarbonImmutable::parse($raw);
            } catch (\Throwable) {
                // Timestamp inválido: cai para agora.
            }
        }

        return CarbonImmutable::now();
    }
}

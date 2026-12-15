<?php

namespace App\Services\Shipping\Carriers;

use App\Enums\ShipmentStatus;
use App\Services\Shipping\Contracts\ShippingCarrier;
use App\Services\Shipping\SuperFreteService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Driver da SuperFrete. Envolve o cliente HTTP {@see SuperFreteService}
 * (que lê `config('services.superfrete')`) e normaliza as respostas.
 *
 * @see https://developers.superfrete.com
 */
class SuperFreteCarrier implements ShippingCarrier
{
    /** Método interno → código de serviço da SuperFrete. */
    private const SERVICE_IDS = [
        'pac' => 1,
        'sedex' => 2,
    ];

    /** Código de serviço da SuperFrete → método interno. */
    private const METHOD_BY_ID = [
        1 => 'pac',
        2 => 'sedex',
    ];

    /** Evento SuperFrete → status interno da remessa. `order.cancelled` é tratado à parte. */
    private const EVENT_STATUS = [
        'order.created' => ShipmentStatus::LabelCreated,
        'order.released' => ShipmentStatus::LabelCreated,
        'order.generated' => ShipmentStatus::LabelCreated,
        'order.posted' => ShipmentStatus::Posted,
        'order.delivered' => ShipmentStatus::Delivered,
    ];

    private const DESCRIPTION = [
        'order.created' => 'Etiqueta criada, aguardando pagamento.',
        'order.released' => 'Etiqueta paga.',
        'order.generated' => 'Etiqueta gerada pela transportadora.',
        'order.posted' => 'Objeto postado.',
        'order.delivered' => 'Objeto entregue ao destinatário.',
        'order.cancelled' => 'Etiqueta cancelada na transportadora.',
    ];

    /** Campo de data correspondente a cada evento no payload. */
    private const TIMESTAMP_FIELD = [
        'order.created' => 'created_at',
        'order.released' => 'paid_at',
        'order.generated' => 'generated_at',
        'order.posted' => 'posted_at',
        'order.delivered' => 'delivered_at',
        'order.cancelled' => 'canceled_at',
    ];

    public function key(): string
    {
        return 'superfrete';
    }

    public function label(): string
    {
        return 'SuperFrete';
    }

    public function calculate(string $fromZip, string $toZip, array $package, array $serviceIds, array $options = []): array
    {
        $quotes = SuperFreteService::calculate(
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
                'error' => (bool) ($quote['has_error'] ?? false),
            ];
        }

        return $out;
    }

    public function createLabel(array $request): array
    {
        $label = SuperFreteService::createLabel($request);

        return [
            'id' => (string) ($label['id'] ?? ''),
            'price' => (float) ($label['price'] ?? 0),
        ];
    }

    public function purchaseLabels(array $ids): array
    {
        $checkout = SuperFreteService::payLabel($ids);
        $purchase = $checkout['purchase'] ?? [];

        $success = ($checkout['success'] ?? false) === true && ($purchase['status'] ?? null) === 'paid';

        $orders = [];
        foreach ($purchase['orders'] ?? [] as $po) {
            $orders[] = [
                'id' => (string) ($po['id'] ?? ''),
                'tracking' => ($po['tracking'] ?? '') ?: null,
                'labelUrl' => $po['print']['url'] ?? null,
            ];
        }

        return ['success' => $success, 'orders' => $orders];
    }

    public function printTags(array $ids): string
    {
        return SuperFreteService::printTag($ids);
    }

    public function orderTracking(string $id): ?string
    {
        return (SuperFreteService::orderInfo($id)['tracking'] ?? '') ?: null;
    }

    public function cancel(string $id, string $description = 'Cancelado pelo usuário'): array
    {
        return SuperFreteService::cancel($id, $description);
    }

    public function balance(): float
    {
        return SuperFreteService::balance();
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
        $secret = config('services.superfrete.webhook_secret');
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

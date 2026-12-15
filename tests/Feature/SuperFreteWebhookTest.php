<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SuperFreteWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.superfrete.webhook_secret', self::SECRET);
    }

    private function shipment(string $orderStatus = 'ready_to_ship', string $shipmentStatus = 'label_created'): Shipment
    {
        $order = Order::factory()->create(['status' => $orderStatus]);

        return Shipment::create([
            'order_id' => $order->id,
            'method' => 'pac',
            'carrier' => 'SuperFrete',
            'superfrete_order_id' => 'SF1',
            'status' => $shipmentStatus,
            'price_cents' => 1861,
            'deadline_days' => 5,
        ]);
    }

    private function send(array $payload, ?string $signature = null): TestResponse
    {
        $body = json_encode($payload);
        $signature ??= hash_hmac('sha256', $body, self::SECRET);

        return $this->call('POST', '/api/v1/webhooks/superfrete', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ME_SIGNATURE' => $signature,
        ], $body);
    }

    public function test_posted_event_marks_shipment_and_order_shipped(): void
    {
        $shipment = $this->shipment();

        $this->send([
            'event' => 'order.posted',
            'data' => ['id' => 'SF1', 'order_id' => 'SF1', 'tracking' => 'AA123456789BR', 'posted_at' => '2024-03-29T23:55:00+00:00'],
        ])->assertOk();

        $this->assertDatabaseHas('shipments', ['id' => $shipment->id, 'status' => 'posted', 'tracking_code' => 'AA123456789BR']);
        $this->assertDatabaseHas('orders', ['id' => $shipment->order_id, 'status' => 'shipped']);
        $this->assertDatabaseHas('shipment_events', ['shipment_id' => $shipment->id, 'status' => 'posted']);
    }

    public function test_delivered_event_closes_order(): void
    {
        $shipment = $this->shipment('shipped', 'posted');

        $this->send([
            'event' => 'order.delivered',
            'data' => ['id' => 'SF1', 'order_id' => 'SF1', 'delivered_at' => '2024-03-30T10:00:00+00:00'],
        ])->assertOk();

        $this->assertDatabaseHas('shipments', ['id' => $shipment->id, 'status' => 'delivered']);
        $this->assertDatabaseHas('orders', ['id' => $shipment->order_id, 'status' => 'delivered']);
    }

    public function test_generated_event_fills_tracking_without_downgrading_posted(): void
    {
        $shipment = $this->shipment('shipped', 'posted');

        $this->send([
            'event' => 'order.generated',
            'data' => ['id' => 'SF1', 'order_id' => 'SF1', 'tracking' => 'AA999888777BR', 'generated_at' => '2024-03-29T23:51:00+00:00'],
        ])->assertOk();

        // Rastreio preenchido, mas status não retrocede de posted para label_created.
        $this->assertDatabaseHas('shipments', ['id' => $shipment->id, 'status' => 'posted', 'tracking_code' => 'AA999888777BR']);
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $shipment = $this->shipment();

        $this->send([
            'event' => 'order.posted',
            'data' => ['id' => 'SF1', 'order_id' => 'SF1'],
        ], 'assinatura-errada')->assertStatus(401);

        $this->assertDatabaseHas('shipments', ['id' => $shipment->id, 'status' => 'label_created']);
        $this->assertDatabaseHas('orders', ['id' => $shipment->order_id, 'status' => 'ready_to_ship']);
    }

    public function test_event_is_idempotent(): void
    {
        $shipment = $this->shipment();

        $payload = [
            'event' => 'order.posted',
            'data' => ['id' => 'SF1', 'order_id' => 'SF1', 'tracking' => 'AA123456789BR', 'posted_at' => '2024-03-29T23:55:00+00:00'],
        ];

        $this->send($payload)->assertOk();
        $this->send($payload)->assertOk();

        $this->assertSame(1, $shipment->events()->where('description', 'Objeto postado.')->count());
    }

    public function test_unknown_shipment_is_acknowledged(): void
    {
        $this->send([
            'event' => 'order.posted',
            'data' => ['id' => 'UNKNOWN', 'order_id' => 'UNKNOWN'],
        ])->assertOk();
    }
}

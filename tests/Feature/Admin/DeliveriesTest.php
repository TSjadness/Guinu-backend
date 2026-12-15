<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeliveriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.superfrete', [
            'base_url' => 'https://sandbox.superfrete.com',
            'token' => 'test-token',
            'user_agent' => 'Guinnu Atacadao (test@example.com)',
            'timeout' => 20,
        ]);
    }

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    private function shipment(Order $order, string $status = 'posted', array $attributes = []): Shipment
    {
        return Shipment::create(array_merge([
            'order_id' => $order->id,
            'method' => 'pac',
            'carrier' => 'Correios',
            'tracking_code' => 'BR123456789BR',
            'status' => $status,
            'price_cents' => 1500,
            'deadline_days' => 7,
        ], $attributes));
    }

    public function test_index_lists_to_ship_orders_and_shipments(): void
    {
        $toShip = Order::factory()->create(['status' => 'ready_to_ship']);
        $shipped = Order::factory()->create(['status' => 'shipped']);
        $this->shipment($shipped);

        $response = $this->withToken($this->adminToken())
            ->getJson('/api/v1/admin/deliveries')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'orderId', 'orderNumber', 'customerName', 'status', 'method', 'deadlineDays', 'events']]]);

        $rows = collect($response->json('data'));
        $this->assertTrue($rows->contains(fn ($r) => $r['status'] === 'to_ship' && $r['orderId'] === $toShip->id));
        $this->assertTrue($rows->contains(fn ($r) => $r['status'] === 'posted' && $r['orderId'] === $shipped->id));
    }

    public function test_ship_order_creates_shipment_and_marks_shipped(): void
    {
        $order = Order::factory()->create(['status' => 'ready_to_ship']);

        $this->withToken($this->adminToken())
            ->postJson('/api/v1/admin/deliveries/ship', ['orderId' => $order->id, 'trackingCode' => 'BR999888777BR'])
            ->assertStatus(201)
            ->assertJsonPath('data.trackingCode', 'BR999888777BR');

        $this->assertDatabaseHas('shipments', ['order_id' => $order->id, 'tracking_code' => 'BR999888777BR', 'status' => 'posted']);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'shipped']);
    }

    public function test_ship_without_tracking_emits_superfrete_label(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/cart' => Http::response(['id' => 'SF777', 'price' => 18.61, 'status' => 'pending'], 200),
            'sandbox.superfrete.com/api/v0/checkout' => Http::response([
                'success' => true,
                'purchase' => [
                    'status' => 'paid',
                    'orders' => [[
                        'id' => 'SF777',
                        'tracking' => 'EC451638075BR',
                        'print' => ['url' => 'https://sandbox.superfrete.com/_etiqueta/pdf/777'],
                    ]],
                ],
            ], 200),
        ]);

        $product = Product::factory()->create(['weight_grams' => 500]);
        $order = Order::factory()->create(['status' => 'ready_to_ship', 'shipping_method' => 'pac', 'customer_cpf' => '12345678909']);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku_base,
            'qty' => 1,
            'unit_price_cents' => 9900,
            'list_price_cents' => 9900,
            'unit_cost_cents' => 2000,
            'discount_cents' => 0,
            'total_cents' => 9900,
        ]);

        $this->withToken($this->adminToken())
            ->postJson('/api/v1/admin/deliveries/ship', ['orderId' => $order->id])
            ->assertStatus(201)
            ->assertJsonPath('data.trackingCode', 'EC451638075BR')
            ->assertJsonPath('data.labelUrl', 'https://sandbox.superfrete.com/_etiqueta/pdf/777');

        $this->assertDatabaseHas('shipments', ['order_id' => $order->id, 'superfrete_order_id' => 'SF777', 'carrier' => 'SuperFrete']);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'shipped']);
    }

    public function test_ship_bulk_emits_and_dispatches_multiple(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/cart' => Http::sequence()
                ->push(['id' => 'SF-A', 'price' => 18.61, 'status' => 'pending'])
                ->push(['id' => 'SF-B', 'price' => 20.00, 'status' => 'pending']),
            'sandbox.superfrete.com/api/v0/checkout' => Http::response([
                'success' => true,
                'purchase' => [
                    'status' => 'paid',
                    'orders' => [
                        ['id' => 'SF-A', 'tracking' => 'AA1BR', 'print' => ['url' => 'https://sandbox.superfrete.com/_etiqueta/a']],
                        ['id' => 'SF-B', 'tracking' => 'BB2BR', 'print' => ['url' => 'https://sandbox.superfrete.com/_etiqueta/b']],
                    ],
                ],
            ], 200),
            'sandbox.superfrete.com/api/v0/tag/print' => Http::response(['url' => 'https://sandbox.superfrete.com/_etiqueta/combinado.pdf'], 200),
        ]);

        $product = Product::factory()->create(['weight_grams' => 500]);
        $orders = collect(['a', 'b'])->map(function () use ($product) {
            $order = Order::factory()->create(['status' => 'ready_to_ship', 'shipping_method' => 'pac', 'customer_cpf' => '12345678909']);
            $order->items()->create([
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku_base,
                'qty' => 1,
                'unit_price_cents' => 9900,
                'list_price_cents' => 9900,
                'unit_cost_cents' => 2000,
                'discount_cents' => 0,
                'total_cents' => 9900,
            ]);

            return $order;
        });

        $this->withToken($this->adminToken())
            ->postJson('/api/v1/admin/deliveries/ship-bulk', ['orderIds' => $orders->pluck('id')->all()])
            ->assertStatus(201)
            ->assertJsonCount(2, 'data.shipped')
            ->assertJsonCount(0, 'data.failed')
            ->assertJsonPath('data.labelUrl', 'https://sandbox.superfrete.com/_etiqueta/combinado.pdf');

        foreach ($orders as $order) {
            $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'shipped']);
            $this->assertDatabaseHas('shipments', ['order_id' => $order->id, 'carrier' => 'SuperFrete']);
        }
    }

    public function test_ship_bulk_reports_invalid_orders(): void
    {
        $invalid = Order::factory()->create(['status' => 'awaiting_payment', 'shipping_method' => 'pac']);

        $this->withToken($this->adminToken())
            ->postJson('/api/v1/admin/deliveries/ship-bulk', ['orderIds' => [$invalid->id, 'inexistente']])
            ->assertStatus(201)
            ->assertJsonCount(0, 'data.shipped')
            ->assertJsonCount(2, 'data.failed');

        $this->assertDatabaseHas('orders', ['id' => $invalid->id, 'status' => 'awaiting_payment']);
    }

    public function test_print_labels_bulk_returns_combined_pdf(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/tag/print' => Http::response(['url' => 'https://sandbox.superfrete.com/_etiqueta/lote.pdf'], 200),
        ]);

        $a = $this->shipment(Order::factory()->create(['status' => 'shipped']), 'posted', ['carrier' => 'SuperFrete', 'superfrete_order_id' => 'SF-A']);
        $b = $this->shipment(Order::factory()->create(['status' => 'shipped']), 'posted', ['carrier' => 'SuperFrete', 'superfrete_order_id' => 'SF-B']);

        $this->withToken($this->adminToken())
            ->postJson('/api/v1/admin/deliveries/labels', ['shipmentIds' => [$a->id, $b->id]])
            ->assertOk()
            ->assertJsonPath('data.labelUrl', 'https://sandbox.superfrete.com/_etiqueta/lote.pdf');
    }

    public function test_print_labels_bulk_rejects_when_none_have_superfrete(): void
    {
        $manual = $this->shipment(Order::factory()->create(['status' => 'shipped']));

        $this->withToken($this->adminToken())
            ->postJson('/api/v1/admin/deliveries/labels', ['shipmentIds' => [$manual->id]])
            ->assertStatus(422);
    }

    public function test_index_includes_label_url(): void
    {
        $order = Order::factory()->create(['status' => 'shipped']);
        $this->shipment($order, 'posted', ['carrier' => 'SuperFrete', 'superfrete_order_id' => 'SF888', 'label_url' => 'https://sandbox.superfrete.com/_etiqueta/pdf/888']);

        $response = $this->withToken($this->adminToken())
            ->getJson('/api/v1/admin/deliveries')
            ->assertOk();

        $row = collect($response->json('data'))->firstWhere('orderId', $order->id);
        $this->assertSame('https://sandbox.superfrete.com/_etiqueta/pdf/888', $row['labelUrl']);
        $this->assertSame('SF888', $row['superFreteId']);
    }

    public function test_reprint_label_regenerates_pdf_url(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/tag/print' => Http::response(['url' => 'https://sandbox.superfrete.com/_etiqueta/pdf/new'], 200),
        ]);

        $order = Order::factory()->create(['status' => 'shipped']);
        $shipment = $this->shipment($order, 'posted', ['carrier' => 'SuperFrete', 'superfrete_order_id' => 'SF999']);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/shipments/{$shipment->id}/label")
            ->assertOk()
            ->assertJsonPath('data.labelUrl', 'https://sandbox.superfrete.com/_etiqueta/pdf/new');

        $this->assertDatabaseHas('shipments', ['id' => $shipment->id, 'label_url' => 'https://sandbox.superfrete.com/_etiqueta/pdf/new']);
    }

    public function test_reprint_label_rejects_manual_shipment(): void
    {
        $order = Order::factory()->create(['status' => 'shipped']);
        $shipment = $this->shipment($order); // sem superfrete_order_id

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/shipments/{$shipment->id}/label")
            ->assertStatus(422);
    }

    public function test_advance_shipment_to_delivered_closes_order(): void
    {
        $order = Order::factory()->create(['status' => 'shipped']);
        $shipment = $this->shipment($order);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/shipments/{$shipment->id}/advance", ['step' => 'delivered'])
            ->assertOk()
            ->assertJsonPath('data.status', 'delivered')
            ->assertJsonPath('data.orderStatus', 'delivered');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'delivered']);
        $this->assertDatabaseHas('shipment_events', ['shipment_id' => $shipment->id]);
    }

    public function test_update_tracking_code(): void
    {
        $order = Order::factory()->create(['status' => 'shipped']);
        $shipment = $this->shipment($order);

        $this->withToken($this->adminToken())
            ->patchJson("/api/v1/admin/shipments/{$shipment->id}", ['trackingCode' => 'BR000111222BR'])
            ->assertOk()
            ->assertJsonPath('data.trackingCode', 'BR000111222BR');

        $this->assertDatabaseHas('shipments', ['id' => $shipment->id, 'tracking_code' => 'BR000111222BR']);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/deliveries')->assertStatus(401);
    }
}

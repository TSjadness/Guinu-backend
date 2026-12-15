<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Enums\ShippingMethod;
use App\Models\Order;
use App\Models\Product;
use App\Models\Settings;
use App\Models\Shipment;
use App\Models\User;
use App\Services\Catalog\SettingsService;
use App\Services\Shipping\ShipmentService;
use App\Services\Shipping\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MelhorEnvioIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('services.melhorenvio', [
            'base_url' => 'https://sandbox.melhorenvio.com.br',
            'token' => 'me-token',
            'user_agent' => 'Guinnu Atacadao (test@example.com)',
            'timeout' => 20,
        ]);

        // Transportadora ativa = Melhor Envio.
        Settings::create(['id' => 'main', 'shipping' => ['carrier' => 'melhorenvio']]);
        SettingsService::flush();
    }

    public function test_quote_uses_melhor_envio_prices_when_active(): void
    {
        Http::fake([
            'sandbox.melhorenvio.com.br/api/v2/me/shipment/calculate' => Http::response([
                ['id' => 1, 'name' => 'PAC', 'price' => 21.40, 'delivery_time' => 6, 'company' => ['name' => 'Correios']],
                ['id' => 2, 'name' => 'SEDEX', 'price' => 38.90, 'delivery_time' => 3, 'company' => ['name' => 'Correios']],
            ], 200),
        ]);

        $quote = ShippingService::quote('01310100', [], 0);

        $pac = collect($quote['options'])->firstWhere('method', 'pac');
        $sedex = collect($quote['options'])->firstWhere('method', 'sedex');

        $this->assertSame(2140, $pac['priceCents']);
        $this->assertSame(7, $pac['deadlineDays']); // 6 + 1 handling
        $this->assertSame(3890, $sedex['priceCents']);
    }

    public function test_quote_falls_back_to_demo_when_api_fails(): void
    {
        Http::fake([
            'sandbox.melhorenvio.com.br/api/v2/me/shipment/calculate' => Http::response([], 500),
        ]);

        $quote = ShippingService::quote('01310100', [], 0);

        // Tabela demo para SP: PAC 1890.
        $pac = collect($quote['options'])->firstWhere('method', 'pac');
        $this->assertSame(1890, $pac['priceCents']);
    }

    public function test_emit_label_creates_pays_generates_and_tracks(): void
    {
        Http::fake([
            'sandbox.melhorenvio.com.br/api/v2/me/cart' => Http::response(['id' => 'ME123', 'price' => 21.40], 200),
            'sandbox.melhorenvio.com.br/api/v2/me/shipment/checkout' => Http::response(['purchase' => ['id' => 'P1', 'status' => 'paid']], 200),
            'sandbox.melhorenvio.com.br/api/v2/me/shipment/generate' => Http::response(['ME123' => []], 200),
            'sandbox.melhorenvio.com.br/api/v2/me/shipment/tracking' => Http::response(['ME123' => ['tracking' => 'BR987654321']], 200),
            'sandbox.melhorenvio.com.br/api/v2/me/shipment/print' => Http::response(['url' => 'https://sandbox.melhorenvio.com.br/label/ME123.pdf'], 200),
        ]);

        $actor = User::factory()->create();
        $product = Product::factory()->create(['weight_grams' => 500, 'length_cm' => 30, 'width_cm' => 20, 'height_cm' => 10]);

        $order = Order::factory()->create([
            'status' => OrderStatus::ReadyToShip->value,
            'shipping_method' => ShippingMethod::Pac->value,
            'customer_cpf' => '12345678909',
            'ship_state' => 'RJ',
        ]);
        $order->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku_base,
            'qty' => 2,
            'unit_price_cents' => 4950,
            'list_price_cents' => 4950,
            'unit_cost_cents' => 2000,
            'discount_cents' => 0,
            'total_cents' => 9900,
        ]);

        $shipment = ShipmentService::emitLabel($order->id, $actor);

        $this->assertSame('BR987654321', $shipment->tracking_code);
        $this->assertSame('ME123', $shipment->superfrete_order_id);
        $this->assertSame('https://sandbox.melhorenvio.com.br/label/ME123.pdf', $shipment->label_url);
        $this->assertSame('Melhor Envio', $shipment->carrier);
        $this->assertSame(ShipmentStatus::Posted, $shipment->status);
        $this->assertSame(2140, $shipment->price_cents);

        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);

        // O carrinho é postado com o volume agregado e o serviço correto.
        Http::assertSent(function (Request $request) {
            if (! str_ends_with($request->url(), '/api/v2/me/cart')) {
                return true;
            }

            return $request['service'] === 1
                && $request['volumes'][0]['weight'] === 1.0 // 2 * 500g, em lista de volumes
                && $request['to']['country_id'] === 'BR';
        });
    }

    public function test_emit_label_aborts_when_checkout_not_paid(): void
    {
        Http::fake([
            'sandbox.melhorenvio.com.br/api/v2/me/cart' => Http::response(['id' => 'ME1', 'price' => 21.40], 200),
            // Sem saldo: o checkout não confirma o pagamento (status != paid).
            'sandbox.melhorenvio.com.br/api/v2/me/shipment/checkout' => Http::response(['purchase' => ['id' => 'P1', 'status' => 'pending']], 200),
        ]);

        $actor = User::factory()->create();
        $product = Product::factory()->create();
        $order = Order::factory()->create([
            'status' => OrderStatus::ReadyToShip->value,
            'shipping_method' => ShippingMethod::Pac->value,
            'customer_cpf' => '12345678909',
        ]);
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

        $this->expectExceptionMessage('Pagamento da etiqueta não confirmado');

        ShipmentService::emitLabel($order->id, $actor);
    }

    public function test_webhook_marks_shipment_posted_via_generic_route(): void
    {
        config()->set('services.melhorenvio.webhook_secret', 'whsec_me');

        $order = Order::factory()->create(['status' => 'ready_to_ship']);
        $shipment = Shipment::create([
            'order_id' => $order->id,
            'method' => 'pac',
            'carrier' => 'Melhor Envio',
            'superfrete_order_id' => 'ME123',
            'status' => 'label_created',
            'price_cents' => 2140,
            'deadline_days' => 6,
        ]);

        $body = json_encode([
            'event' => 'order.posted',
            'data' => ['id' => 'ME123', 'order_id' => 'ME123', 'tracking' => 'BR987654321', 'posted_at' => '2024-03-29T23:55:00+00:00'],
        ]);

        $this->call('POST', '/api/v1/webhooks/shipping/melhorenvio', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ME_SIGNATURE' => hash_hmac('sha256', $body, 'whsec_me'),
        ], $body)->assertOk();

        $this->assertDatabaseHas('shipments', ['id' => $shipment->id, 'status' => 'posted', 'tracking_code' => 'BR987654321']);
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'shipped']);
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        config()->set('services.melhorenvio.webhook_secret', 'whsec_me');

        $body = json_encode(['event' => 'order.posted', 'data' => ['id' => 'ME123', 'order_id' => 'ME123']]);

        $this->call('POST', '/api/v1/webhooks/shipping/melhorenvio', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_ME_SIGNATURE' => 'assinatura-errada',
        ], $body)->assertStatus(401);
    }
}

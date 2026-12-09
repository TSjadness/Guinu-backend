<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\ShipmentStatus;
use App\Enums\ShippingMethod;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Shipping\ShipmentService;
use App\Services\Shipping\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SuperFreteIntegrationTest extends TestCase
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

    public function test_quote_uses_superfrete_prices_when_enabled(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/calculator' => Http::response([
                ['id' => 1, 'name' => 'PAC', 'price' => 18.61, 'delivery_time' => 5, 'company' => ['name' => 'Correios'], 'has_error' => false],
                ['id' => 2, 'name' => 'SEDEX', 'price' => 32.00, 'delivery_time' => 2, 'company' => ['name' => 'Correios'], 'has_error' => false],
            ], 200),
        ]);

        $quote = ShippingService::quote('01310100', [], 0);

        $pac = collect($quote['options'])->firstWhere('method', 'pac');
        $sedex = collect($quote['options'])->firstWhere('method', 'sedex');

        $this->assertSame(1861, $pac['priceCents']);
        $this->assertSame(6, $pac['deadlineDays']); // 5 + 1 handling
        $this->assertSame(3200, $sedex['priceCents']);
    }

    public function test_quote_falls_back_to_demo_when_api_fails(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/calculator' => Http::response([], 500),
        ]);

        $quote = ShippingService::quote('01310100', [], 0);

        // Tabela demo para SP: PAC 1890
        $pac = collect($quote['options'])->firstWhere('method', 'pac');
        $this->assertSame(1890, $pac['priceCents']);
    }

    public function test_emit_label_creates_pays_and_tracks(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/cart' => Http::response(['id' => 'SF123', 'price' => 18.61, 'status' => 'pending'], 200),
            'sandbox.superfrete.com/api/v0/checkout' => Http::response([
                'success' => true,
                'purchase' => [
                    'id' => 'SF123',
                    'status' => 'paid',
                    'orders' => [[
                        'id' => 'SF123',
                        'tracking' => 'EC451638075BR',
                        'print' => ['url' => 'https://sandbox.superfrete.com/_etiqueta/pdf/xyz'],
                    ]],
                ],
            ], 200),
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

        $this->assertSame('EC451638075BR', $shipment->tracking_code);
        $this->assertSame('SF123', $shipment->superfrete_order_id);
        $this->assertSame('https://sandbox.superfrete.com/_etiqueta/pdf/xyz', $shipment->label_url);
        $this->assertSame('SuperFrete', $shipment->carrier);
        $this->assertSame(ShipmentStatus::Posted, $shipment->status);
        $this->assertSame(1861, $shipment->price_cents);

        $order->refresh();
        $this->assertSame(OrderStatus::Shipped, $order->status);
        $this->assertSame('EC451638075BR', $order->tracking_code);

        Http::assertSent(function (Request $request) {
            if (! str_ends_with($request->url(), '/api/v0/cart')) {
                return true;
            }

            return $request['service'] === 1
                && $request['to']['document'] === '12345678909'
                && $request['volumes']['weight'] === 1.0; // 2 * 500g
        });
    }

    public function test_emit_label_aborts_when_payment_not_confirmed(): void
    {
        Http::fake([
            'sandbox.superfrete.com/api/v0/cart' => Http::response(['id' => 'SF1', 'price' => 18.61, 'status' => 'pending'], 200),
            // Checkout sem saldo responde 200 vazio (não libera a compra)
            'sandbox.superfrete.com/api/v0/checkout' => Http::response([], 200),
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

        // Pedido permanece não enviado
        $this->assertSame(OrderStatus::ReadyToShip, $order->fresh()->status);
    }

    public function test_emit_label_rejects_non_ready_order(): void
    {
        $actor = User::factory()->create();
        $order = Order::factory()->create(['status' => OrderStatus::AwaitingPayment->value]);

        $this->expectExceptionMessage('Apenas pedidos prontos para envio podem ser despachados.');

        ShipmentService::emitLabel($order->id, $actor);
    }
}

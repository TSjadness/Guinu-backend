<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakesMercadoPago;
use Tests\TestCase;

class MercadoPagoPaymentTest extends TestCase
{
    use FakesMercadoPago, RefreshDatabase;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMercadoPago();
        $this->variant = $this->makeVariant();
        DB::table('counters')->insert(['id' => 'order', 'value' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_pix_order_creates_pending_payment_with_qr_code(): void
    {
        $this->postJson('/api/v1/orders', $this->orderPayload(['totalCents' => 11295]))
            ->assertStatus(201)
            ->assertJsonPath('data.payment.status', 'pending')
            ->assertJsonPath('data.payment.pixCode', '00020126-PIX-COPIA-E-COLA')
            ->assertJsonPath('data.payment.pixQrCodeBase64', 'iVBORw0KGgoBASE64==');

        $this->assertDatabaseHas('payments', [
            'method' => 'pix',
            'status' => PaymentStatus::Pending->value,
            'gateway_id' => 'ORDTEST1',
        ]);
    }

    public function test_card_refused_cancels_order(): void
    {
        $payload = $this->orderPayload([
            'totalCents' => 11790,
            'payment' => ['method' => 'credit_card', 'installments' => 1, 'cardToken' => 'tok-refused', 'paymentMethodId' => 'visa'],
        ]);

        $orderId = $this->postJson('/api/v1/orders', $payload)->assertStatus(201)->json('data.orderId');

        $this->assertDatabaseHas('payments', ['order_id' => $orderId, 'status' => PaymentStatus::Refused->value]);
        $this->assertDatabaseHas('orders', ['id' => $orderId, 'status' => OrderStatus::Canceled->value]);
    }

    public function test_gateway_unavailable_cancels_order_gracefully(): void
    {
        config(['services.mercadopago.access_token' => null]);

        $orderId = $this->postJson('/api/v1/orders', $this->orderPayload(['totalCents' => 11295]))
            ->assertStatus(201)
            ->json('data.orderId');

        $this->assertDatabaseHas('payments', ['order_id' => $orderId, 'status' => PaymentStatus::Refused->value]);
    }

    public function test_webhook_approves_pending_payment(): void
    {
        $orderId = $this->postJson('/api/v1/orders', $this->orderPayload(['totalCents' => 11295]))
            ->assertStatus(201)->json('data.orderId');

        $payment = Payment::where('order_id', $orderId)->firstOrFail();

        $ts = '1700000000';
        $this->postJson('/api/v1/webhooks/mercadopago',
            ['type' => 'order', 'data' => ['id' => $payment->gateway_id]],
            [
                'x-request-id' => 'req-1',
                'x-signature' => $this->mpSignature($payment->gateway_id, 'req-1', $ts),
            ],
        )->assertOk();

        $this->assertDatabaseHas('orders', ['id' => $orderId, 'status' => OrderStatus::PaymentApproved->value]);
        $this->assertDatabaseHas('payments', ['id' => $payment->id, 'status' => PaymentStatus::Approved->value]);
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $this->postJson('/api/v1/webhooks/mercadopago',
            ['type' => 'order', 'data' => ['id' => 'ORDTEST1']],
            ['x-request-id' => 'req-1', 'x-signature' => 'ts=1700000000,v1=deadbeef'],
        )->assertStatus(401);
    }

    public function test_webhook_fails_closed_in_production_without_secret(): void
    {
        $this->app['env'] = 'production';
        config(['app.env' => 'production', 'services.mercadopago.webhook_secret' => null]);

        $this->postJson('/api/v1/webhooks/mercadopago',
            ['type' => 'order', 'data' => ['id' => 'ORDTEST1']],
            ['x-request-id' => 'req-1'],
        )->assertStatus(401);
    }

    private function makeVariant(int $priceCents = 9900): ProductVariant
    {
        $category = Category::factory()->create(['status' => 'active']);
        $product = Product::factory()->create(['category_id' => $category->id, 'price_cents' => $priceCents]);
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'active' => true,
            'color_code' => 'white',
            'size' => 'M',
        ]);
        InventoryItem::factory()->create([
            'variant_id' => $variant->id,
            'product_id' => $product->id,
            'sku' => $variant->sku,
            'on_hand' => 10,
            'reserved' => 0,
        ]);

        return $variant;
    }

    private function orderPayload(array $overrides = []): array
    {
        return array_merge([
            'idempotencyKey' => 'mp-key-'.uniqid(),
            'lines' => [['variantId' => $this->variant->id, 'qty' => 1]],
            'expectedTotalCents' => $overrides['totalCents'] ?? 11295,
            'acceptTerms' => true,
            'customer' => [
                'name' => 'João Silva',
                'email' => 'joao@test.com',
                'cpf' => '529.982.247-25',
                'phone' => '11999999999',
            ],
            'address' => [
                'recipient' => 'João Silva',
                'zipCode' => '01310100',
                'street' => 'Av. Paulista',
                'number' => '1000',
                'district' => 'Bela Vista',
                'city' => 'São Paulo',
                'state' => 'SP',
            ],
            'shippingMethod' => 'pac',
            'payment' => ['method' => 'pix'],
        ], $overrides);
    }
}

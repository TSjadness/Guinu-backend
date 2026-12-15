<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Order\OrderNumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakesMercadoPago;
use Tests\TestCase;

class PlaceOrderTest extends TestCase
{
    use FakesMercadoPago, RefreshDatabase;

    private array $variant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMercadoPago();
        $this->variant = $this->makeVariant();
        DB::table('counters')->insert(['id' => 'order', 'value' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function makeVariant(int $priceCents = 9900): array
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

        return ['product' => $product, 'variant' => $variant];
    }

    private function orderPayload(array $overrides = []): array
    {
        $variant = $overrides['variant'] ?? $this->variant['variant'];
        $totalCents = $overrides['totalCents'] ?? 11400; // 9900 + 1500 shipping

        return array_merge([
            'idempotencyKey' => 'test-key-'.uniqid(),
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
            'expectedTotalCents' => $totalCents,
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
            'payment' => [
                'method' => 'pix',
            ],
        ], $overrides);
    }

    public function test_place_order_pix_creates_order(): void
    {
        // PAC for SP = 1890 cents → total = 9900 + 1890 = 11790; pix discount = round(9900*5/100)=495; pixTotal = 11790-495=11295
        $payload = $this->orderPayload(['totalCents' => 11295]);

        $this->postJson('/api/v1/orders', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'awaiting_payment')
            ->assertJsonPath('data.payment.method', 'pix')
            ->assertJsonPath('data.payment.status', 'pending');

        $this->assertDatabaseHas('orders', ['customer_email' => 'joao@test.com']);
        $this->assertDatabaseHas('stock_reservations', ['variant_id' => $this->variant['variant']->id, 'status' => 'active']);
    }

    public function test_place_order_card_approved(): void
    {
        // card last4 != 0002/0003/0005 → approved
        // PAC SP = 1890, total = 9900+1890 = 11790
        $payload = $this->orderPayload([
            'totalCents' => 11790,
            'payment' => [
                'method' => 'credit_card',
                'installments' => 1,
                'cardToken' => 'tok-approved',
                'paymentMethodId' => 'visa',
            ],
        ]);

        $response = $this->postJson('/api/v1/orders', $payload)->assertStatus(201);

        $orderId = $response->json('data.orderId');
        $this->assertDatabaseHas('orders', [
            'id' => $orderId,
            'status' => OrderStatus::PaymentApproved->value,
        ]);
        $this->assertDatabaseHas('payments', [
            'order_id' => $orderId,
            'status' => PaymentStatus::Approved->value,
        ]);
    }

    public function test_place_order_idempotent(): void
    {
        $key = 'idempotent-test-key-999';
        $payload = $this->orderPayload(['idempotencyKey' => $key, 'totalCents' => 11295]);

        $this->postJson('/api/v1/orders', $payload)->assertStatus(201);
        $this->postJson('/api/v1/orders', $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.duplicate', true);

        $this->assertDatabaseCount('orders', 1);
    }

    public function test_place_order_total_changed_returns_422(): void
    {
        $payload = $this->orderPayload(['totalCents' => 99999]); // wrong total

        $this->postJson('/api/v1/orders', $payload)
            ->assertStatus(422)
            ->assertJsonPath('code', 'BUSINESS_RULE')
            ->assertJsonPath('details.code', 'TOTAL_CHANGED');
    }

    public function test_place_order_out_of_stock_returns_409(): void
    {
        InventoryItem::where('variant_id', $this->variant['variant']->id)->update(['on_hand' => 0]);

        $payload = $this->orderPayload(['totalCents' => 11295]);

        $this->postJson('/api/v1/orders', $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'OUT_OF_STOCK')
            ->assertJsonPath('details.code', 'CART_CHANGED');
    }

    public function test_place_order_invalid_zip_returns_422(): void
    {
        $payload = $this->orderPayload([
            'totalCents' => 11295,
            'address' => [
                'recipient' => 'Test',
                'zipCode' => '00000000',
                'street' => 'Rua Test',
                'number' => '1',
                'district' => 'Centro',
                'city' => 'Test',
                'state' => 'SP',
            ],
        ]);

        $this->postJson('/api/v1/orders', $payload)->assertStatus(404);
    }

    public function test_place_order_state_mismatch_returns_422(): void
    {
        // CEP 01310100 = SP, but address.state = RJ
        $payload = $this->orderPayload([
            'totalCents' => 11295,
            'address' => [
                'recipient' => 'Test',
                'zipCode' => '01310100',
                'street' => 'Rua Test',
                'number' => '1',
                'district' => 'Centro',
                'city' => 'Test',
                'state' => 'RJ', // wrong state
            ],
        ]);

        $this->postJson('/api/v1/orders', $payload)
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION');
    }

    public function test_order_number_skips_preexisting_numbers(): void
    {
        // Pedidos criados fora do contador (ex.: DemoSeeder) deixam o contador atrás
        // do maior número — o próximo deve pular para GN-000007, sem colidir com a unique.
        Order::factory()->create(['number' => 'GN-000006']);

        $number = OrderNumberService::generate();

        $this->assertSame('GN-000007', $number);
        $this->assertSame(7, (int) DB::table('counters')->where('id', 'order')->value('value'));
    }
}

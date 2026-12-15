<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakesMercadoPago;
use Tests\TestCase;

class ConcurrencyTest extends TestCase
{
    use FakesMercadoPago, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeMercadoPago();
        DB::table('counters')->insert(['id' => 'order', 'value' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function makeVariant(int $onHand = 1): array
    {
        $category = Category::factory()->create(['status' => 'active']);
        $product = Product::factory()->create(['category_id' => $category->id, 'price_cents' => 9900]);
        $variant = ProductVariant::factory()->create([
            'product_id' => $product->id,
            'active' => true,
            'color_code' => 'white',
            'size' => 'M',
        ]);
        $inv = InventoryItem::factory()->create([
            'variant_id' => $variant->id,
            'product_id' => $product->id,
            'sku' => $variant->sku,
            'on_hand' => $onHand,
            'reserved' => 0,
        ]);

        return ['product' => $product, 'variant' => $variant, 'inventory' => $inv];
    }

    private function orderPayload(array $overrides = []): array
    {
        $variantId = $overrides['variantId'] ?? null;

        return array_merge([
            'idempotencyKey' => 'key-'.uniqid(),
            'lines' => [['variantId' => $variantId, 'qty' => 1]],
            'expectedTotalCents' => 11295,
            'acceptTerms' => true,
            'customer' => [
                'name' => 'Test User',
                'email' => 'test@example.com',
                'cpf' => '529.982.247-25',
                'phone' => '11999999999',
            ],
            'address' => [
                'recipient' => 'Test User',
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

    public function test_last_unit_only_one_order_succeeds(): void
    {
        $data = $this->makeVariant(onHand: 1);
        $variantId = $data['variant']->id;

        $first = $this->postJson('/api/v1/orders', $this->orderPayload([
            'variantId' => $variantId,
            'idempotencyKey' => 'race-first',
        ]));

        $second = $this->postJson('/api/v1/orders', $this->orderPayload([
            'variantId' => $variantId,
            'idempotencyKey' => 'race-second',
            'customer' => [
                'name' => 'Other User',
                'email' => 'other@example.com',
                'cpf' => '529.982.247-25',
                'phone' => '11999999998',
            ],
        ]));

        $first->assertStatus(201);
        $second->assertStatus(409)->assertJsonPath('code', 'OUT_OF_STOCK');

        $this->assertDatabaseCount('orders', 1);

        $inv = InventoryItem::where('variant_id', $variantId)->first();
        $this->assertSame(1, $inv->reserved);
    }

    public function test_idempotency_key_prevents_duplicate_order(): void
    {
        $data = $this->makeVariant(onHand: 5);
        $variantId = $data['variant']->id;

        $payload = $this->orderPayload([
            'variantId' => $variantId,
            'idempotencyKey' => 'idem-key-abc',
        ]);

        $this->postJson('/api/v1/orders', $payload)->assertStatus(201);
        $this->postJson('/api/v1/orders', $payload)
            ->assertStatus(200)
            ->assertJsonPath('data.duplicate', true);

        $this->assertDatabaseCount('orders', 1);

        $inv = InventoryItem::where('variant_id', $variantId)->first();
        $this->assertSame(1, $inv->reserved, 'Idempotent replay must not double-reserve stock');
    }

    public function test_reservation_idempotency_key_prevents_double_reserve(): void
    {
        $data = $this->makeVariant(onHand: 5);
        $variantId = $data['variant']->id;
        $fakeOrderId = 'order-uuid-test-123';

        DB::beginTransaction();
        InventoryService::reserve($fakeOrderId, $variantId, 1, now()->addMinutes(30));
        DB::commit();

        DB::beginTransaction();
        InventoryService::reserve($fakeOrderId, $variantId, 1, now()->addMinutes(30));
        DB::commit();

        $inv = InventoryItem::where('variant_id', $variantId)->first();
        $this->assertSame(1, $inv->reserved, 'Second reserve call with same orderId+variantId must be no-op');
    }

    public function test_order_numbers_are_sequential_and_unique(): void
    {
        $data = $this->makeVariant(onHand: 20);
        $variantId = $data['variant']->id;

        $keys = ['seq-key-1', 'seq-key-2', 'seq-key-3', 'seq-key-4', 'seq-key-5'];
        $orderIds = [];

        foreach ($keys as $key) {
            $res = $this->postJson('/api/v1/orders', $this->orderPayload([
                'variantId' => $variantId,
                'idempotencyKey' => $key,
            ]));
            $res->assertStatus(201);
            $orderIds[] = $res->json('data.orderId');
        }

        $numbers = Order::whereIn('id', $orderIds)->pluck('number')->sort()->values()->toArray();
        $this->assertSame(['GN-000001', 'GN-000002', 'GN-000003', 'GN-000004', 'GN-000005'], $numbers);
        $this->assertSame(count($numbers), count(array_unique($numbers)));
    }
}

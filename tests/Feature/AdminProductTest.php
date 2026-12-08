<?php

namespace Tests\Feature;

use App\Enums\ProductStatus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminProductTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_products(): void
    {
        Product::factory()->count(3)->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/products')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['total']]);
    }

    public function test_list_filters_by_status(): void
    {
        Product::factory()->create(['status' => ProductStatus::Active->value]);
        Product::factory()->draft()->create();

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/products?status=draft')
            ->assertOk();

        $this->assertSame(1, $response->json('meta.total'));
    }

    public function test_admin_can_show_product(): void
    {
        $product = Product::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson("/api/v1/admin/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $product->id);
    }

    public function test_admin_can_create_product(): void
    {
        $category = Category::factory()->create();

        $payload = [
            'name' => 'Camiseta Teste',
            'skuBase' => 'CAM-TEST',
            'categoryId' => $category->id,
            'status' => 'draft',
            'channel' => 'retail',
            'costCents' => 2000,
            'priceCents' => 9900,
            'colors' => [
                ['name' => 'Preto', 'hex' => '#000000'],
            ],
            'variants' => [
                ['colorCode' => '#000000', 'size' => 'M', 'initialStock' => 10],
            ],
            'images' => [],
            'shipping' => [
                'weightGrams' => 300,
                'lengthCm' => 20,
                'widthCm' => 15,
                'heightCm' => 5,
            ],
        ];

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/products', $payload)
            ->assertCreated()
            ->assertJsonPath('data.skuBase', 'CAM-TEST');

        $this->assertDatabaseHas('products', ['sku_base' => 'CAM-TEST']);
    }

    public function test_create_product_generates_inventory_item(): void
    {
        $category = Category::factory()->create();

        $payload = [
            'name' => 'Calça Jeans',
            'skuBase' => 'CJ-001',
            'categoryId' => $category->id,
            'status' => 'draft',
            'channel' => 'retail',
            'costCents' => 4000,
            'priceCents' => 14900,
            'colors' => [['name' => 'Azul', 'hex' => '#0000FF']],
            'variants' => [
                ['colorCode' => '#0000FF', 'size' => '40', 'initialStock' => 5],
            ],
            'images' => [],
            'shipping' => ['weightGrams' => 500, 'lengthCm' => 30, 'widthCm' => 20, 'heightCm' => 5],
        ];

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/products', $payload)
            ->assertCreated();

        // hex #0000FF → remove non-alphanum → 0000FF → first 3 → 000
        $this->assertDatabaseHas('inventory_items', ['sku' => 'CJ-001-000-40', 'on_hand' => 5]);
    }

    public function test_admin_can_update_product_name(): void
    {
        $product = Product::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/products/{$product->id}", ['name' => 'Novo Nome'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Novo Nome');
    }

    public function test_admin_can_set_product_status(): void
    {
        $product = Product::factory()->draft()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->patchJson("/api/v1/admin/products/{$product->id}/status", ['status' => 'active'])
            ->assertOk()
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('products', ['id' => $product->id, 'status' => 'active']);
    }

    public function test_admin_can_duplicate_product(): void
    {
        $product = Product::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/products/{$product->id}/duplicate")
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft');

        $this->assertDatabaseCount('products', 2);
    }

    public function test_admin_can_delete_draft_product(): void
    {
        $product = Product::factory()->draft()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->deleteJson("/api/v1/admin/products/{$product->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('products', ['id' => $product->id]);
    }

    public function test_cannot_delete_product_with_orders(): void
    {
        $product = Product::factory()->create(['has_sales' => true, 'sold_count' => 1]);

        $this->actingAs($this->admin(), 'sanctum')
            ->deleteJson("/api/v1/admin/products/{$product->id}")
            ->assertUnprocessable(); // BUSINESS_RULE → 422
    }

    public function test_unauthenticated_cannot_access_admin_products(): void
    {
        $this->getJson('/api/v1/admin/products')->assertUnauthorized();
    }

    public function test_customer_cannot_access_admin_products(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/v1/admin/products')
            ->assertForbidden();
    }
}

<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductsTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    private function productPayload(array $overrides = []): array
    {
        $category = Category::factory()->create(['status' => 'active']);

        return array_merge([
            'name' => 'Camiseta Teste',
            'skuBase' => 'CAM-TESTE',
            'categoryId' => $category->id,
            'status' => 'active',
            'channel' => 'retail',
            'costCents' => 1000,
            'priceCents' => 5000,
            'colors' => [['name' => 'Preto', 'hex' => '#000000']],
            'sizes' => ['M', 'G'],
            'variants' => [
                ['colorCode' => 'preto', 'size' => 'M', 'minStock' => 2, 'active' => true, 'initialStock' => 10],
                ['colorCode' => 'preto', 'size' => 'G', 'minStock' => 2, 'active' => true, 'initialStock' => 0],
            ],
            'shipping' => ['weightGrams' => 300, 'lengthCm' => 20, 'widthCm' => 20, 'heightCm' => 5],
        ], $overrides);
    }

    public function test_creates_product_with_variants_and_inventory(): void
    {
        $response = $this->withToken($this->adminToken())
            ->postJson('/api/v1/admin/products', $this->productPayload())
            ->assertStatus(201)
            ->assertJsonPath('data.name', 'Camiseta Teste')
            ->assertJsonPath('data.status', 'active');

        $id = $response->json('data.id');

        $this->assertDatabaseHas('products', ['id' => $id, 'sku_base' => 'CAM-TESTE']);
        $this->assertDatabaseHas('inventory_items', ['product_id' => $id, 'on_hand' => 10]);
        $this->assertCount(2, $response->json('data.variants'));
        $this->assertNotNull($response->json('data.variants.0.inventory'));
    }

    public function test_index_returns_enriched_rows(): void
    {
        $token = $this->adminToken();
        $this->withToken($token)->postJson('/api/v1/admin/products', $this->productPayload())->assertStatus(201);

        $this->withToken($token)
            ->getJson('/api/v1/admin/products?perPage=10')
            ->assertOk()
            ->assertJsonStructure(['data' => [[
                'id', 'name', 'slug', 'skuBase', 'image', 'status', 'channel',
                'priceCents', 'promoPriceCents', 'colors', 'variantsCount',
                'onHand', 'available', 'stockState', 'categoryName', 'updatedAt',
            ]], 'meta' => ['currentPage', 'lastPage', 'perPage', 'total']])
            ->assertJsonPath('data.0.onHand', 10)
            ->assertJsonPath('data.0.stockState', 'ok')
            ->assertJsonPath('data.0.variantsCount', 2);
    }

    public function test_status_change_and_duplicate_and_delete(): void
    {
        $token = $this->adminToken();
        $id = $this->withToken($token)->postJson('/api/v1/admin/products', $this->productPayload())->json('data.id');

        $this->withToken($token)->patchJson("/api/v1/admin/products/{$id}/status", ['status' => 'draft'])
            ->assertOk()->assertJsonPath('data.status', 'draft');

        $this->withToken($token)->postJson("/api/v1/admin/products/{$id}/duplicate")
            ->assertStatus(201)->assertJsonPath('data.status', 'draft');

        $this->withToken($token)->deleteJson("/api/v1/admin/products/{$id}")->assertStatus(204);
        $this->assertSoftDeleted('products', ['id' => $id]);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/products')->assertStatus(401);
    }
}

<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private string $token;

    private string $variantId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->token = User::factory()->admin()->create()->createToken('api')->plainTextToken;

        $category = Category::factory()->create(['status' => 'active']);
        $product = $this->withToken($this->token)->postJson('/api/v1/admin/products', [
            'name' => 'Camiseta Estoque',
            'skuBase' => 'CAM-EST',
            'categoryId' => $category->id,
            'status' => 'active',
            'channel' => 'retail',
            'costCents' => 1000,
            'priceCents' => 5000,
            'colors' => [['name' => 'Preto', 'hex' => '#000000']],
            'sizes' => ['M'],
            'variants' => [['colorCode' => 'preto', 'size' => 'M', 'minStock' => 2, 'active' => true, 'initialStock' => 10]],
            'shipping' => ['weightGrams' => 300, 'lengthCm' => 20, 'widthCm' => 20, 'heightCm' => 5],
        ])->json('data');

        $this->variantId = collect($product['variants'])->firstWhere('size', 'M')['id'];
    }

    public function test_index_returns_enriched_rows(): void
    {
        $this->withToken($this->token)
            ->getJson('/api/v1/admin/inventory')
            ->assertOk()
            ->assertJsonStructure(['data' => [[
                'variantId', 'sku', 'productId', 'productName', 'colorName', 'colorHex',
                'size', 'image', 'onHand', 'reserved', 'available', 'minStock', 'active', 'level', 'updatedAt',
            ]]])
            ->assertJsonPath('data.0.onHand', 10)
            ->assertJsonPath('data.0.active', true);
    }

    public function test_adjust_entry_increases_stock_and_logs_movement(): void
    {
        $this->withToken($this->token)
            ->postJson('/api/v1/admin/inventory/adjust', ['variantId' => $this->variantId, 'mode' => 'entry', 'qty' => 5, 'reason' => 'Reposição'])
            ->assertOk()
            ->assertJsonPath('data.onHand', 15);

        $this->withToken($this->token)
            ->getJson("/api/v1/admin/inventory/{$this->variantId}/movements")
            ->assertOk()
            ->assertJsonFragment(['type' => 'adjust', 'qty' => 5]);
    }

    public function test_update_record_sets_min_stock_and_variant_active(): void
    {
        $this->withToken($this->token)
            ->patchJson("/api/v1/admin/inventory/{$this->variantId}", ['minStock' => 7, 'active' => false])
            ->assertOk()
            ->assertJsonPath('data.minStock', 7)
            ->assertJsonPath('data.active', false);

        $this->assertDatabaseHas('product_variants', ['id' => $this->variantId, 'active' => false, 'min_stock' => 7]);
    }

    public function test_delete_record(): void
    {
        $this->withToken($this->token)
            ->deleteJson("/api/v1/admin/inventory/{$this->variantId}")
            ->assertStatus(204);

        $this->assertDatabaseMissing('inventory_items', ['variant_id' => $this->variantId]);
    }
}

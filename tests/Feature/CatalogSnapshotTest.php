<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Review;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogSnapshotTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(array $overrides = []): Product
    {
        $category = Category::factory()->create(['status' => 'active']);
        $product = Product::factory()->create(array_merge(['category_id' => $category->id], $overrides));
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'active' => true]);
        InventoryItem::factory()->create([
            'variant_id' => $variant->id,
            'product_id' => $product->id,
            'sku' => $variant->sku,
            'on_hand' => 10,
            'reserved' => 0,
        ]);

        return $product;
    }

    public function test_snapshot_returns_all_sections(): void
    {
        $this->makeProduct();

        $this->getJson('/api/v1/catalog/snapshot')
            ->assertOk()
            ->assertJsonStructure(['data' => [
                'products' => [['id', 'slug', 'variants', 'images', 'colors', 'priceCents', 'seo', 'shipping', 'wholesale']],
                'categories' => [['id', 'slug', 'status', 'seo']],
                'collections',
                'inventory' => [['id', 'variantId', 'productId', 'onHand', 'reserved']],
                'banners',
                'settings' => ['id', 'store', 'payments', 'shipping', 'wholesale', 'returns', 'appearance'],
                'sizeTables',
                'reviews',
                'slugRedirects',
            ]]);
    }

    public function test_snapshot_excludes_drafts_and_wholesale_only(): void
    {
        $this->makeProduct(); // visível
        $this->makeProduct(['status' => 'draft']);
        $this->makeProduct(['channel' => 'wholesale']);

        $response = $this->getJson('/api/v1/catalog/snapshot')->assertOk();

        $this->assertCount(1, $response->json('data.products'));
    }

    public function test_snapshot_includes_only_approved_reviews(): void
    {
        $product = $this->makeProduct();
        Review::factory()->create(['product_id' => $product->id, 'status' => 'approved']);
        Review::factory()->create(['product_id' => $product->id, 'status' => 'pending']);

        $response = $this->getJson('/api/v1/catalog/snapshot')->assertOk();

        $this->assertCount(1, $response->json('data.reviews'));
    }
}

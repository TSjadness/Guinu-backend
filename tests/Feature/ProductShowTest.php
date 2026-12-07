<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SlugRedirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductShowTest extends TestCase
{
    use RefreshDatabase;

    private function makeActiveProduct(array $overrides = []): Product
    {
        $category = Category::factory()->create(['status' => 'active']);
        $product = Product::factory()->create(array_merge(['category_id' => $category->id], $overrides));
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'active' => true, 'color_code' => 'black']);
        InventoryItem::factory()->create([
            'variant_id' => $variant->id,
            'product_id' => $product->id,
            'sku' => $variant->sku,
            'on_hand' => 20,
            'reserved' => 0,
        ]);

        return $product;
    }

    public function test_returns_product_data(): void
    {
        $product = $this->makeActiveProduct();

        $this->getJson("/api/v1/products/{$product->slug}")
            ->assertOk()
            ->assertJsonPath('data.product.slug', $product->slug)
            ->assertJsonStructure([
                'data' => ['product', 'stock', 'prices', 'basePrice', 'pixPriceCents', 'installments', 'reviews', 'reviewSummary'],
            ]);
    }

    public function test_returns_404_for_unknown_slug(): void
    {
        $this->getJson('/api/v1/products/nonexistent-slug')
            ->assertStatus(404);
    }

    public function test_returns_404_for_draft_product(): void
    {
        $product = $this->makeActiveProduct(['status' => 'draft']);

        $this->getJson("/api/v1/products/{$product->slug}")
            ->assertStatus(404);
    }

    public function test_returns_301_with_redirect_slug(): void
    {
        $product = $this->makeActiveProduct();
        SlugRedirect::create([
            'entity' => 'product',
            'old_slug' => 'old-camiseta-slug',
            'target_id' => $product->id,
        ]);

        $this->getJson('/api/v1/products/old-camiseta-slug')
            ->assertStatus(301)
            ->assertJsonPath('redirect.slug', $product->slug)
            ->assertJsonPath('redirect.permanent', true);
    }

    public function test_does_not_expose_cost_cents(): void
    {
        $product = $this->makeActiveProduct();

        $response = $this->getJson("/api/v1/products/{$product->slug}");

        $productData = $response->json('data.product');
        $this->assertArrayNotHasKey('cost_cents', $productData);
        $this->assertArrayNotHasKey('costCents', $productData);
    }

    public function test_stock_map_has_variant_id(): void
    {
        $product = $this->makeActiveProduct();
        $variantId = $product->variants->first()->id;

        $response = $this->getJson("/api/v1/products/{$product->slug}");

        $this->assertArrayHasKey($variantId, $response->json('data.stock'));
    }

    public function test_pix_price_is_5_percent_less(): void
    {
        $product = $this->makeActiveProduct(['price_cents' => 16990]);

        $response = $this->getJson("/api/v1/products/{$product->slug}");

        // pixPriceCents = 16990 - round(16990 * 5 / 100) = 16990 - 850 = 16140
        $response->assertJsonPath('data.pixPriceCents', 16140);
    }
}

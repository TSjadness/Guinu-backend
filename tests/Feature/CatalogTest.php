<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Collection;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private function makeProduct(array $overrides = []): Product
    {
        $category = Category::factory()->create(['status' => 'active']);
        $product = Product::factory()->create(array_merge(['category_id' => $category->id], $overrides));
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'active' => true]);
        InventoryItem::factory()->create(['variant_id' => $variant->id, 'product_id' => $product->id, 'sku' => $variant->sku, 'on_hand' => 10, 'reserved' => 0]);

        return $product;
    }

    public function test_home_returns_ok(): void
    {
        $this->getJson('/api/v1/home')
            ->assertOk()
            ->assertJsonStructure(['data' => ['heroBanners', 'sections', 'settings']]);
    }

    public function test_navigation_returns_categories_and_settings(): void
    {
        Category::factory()->create(['status' => 'active', 'parent_id' => null]);

        $this->getJson('/api/v1/navigation')
            ->assertOk()
            ->assertJsonStructure(['data' => ['categories', 'freeShippingMinCents', 'pixDiscountPercent', 'returnsWindowDays']]);
    }

    public function test_products_list_returns_paginated(): void
    {
        $this->makeProduct();
        $this->makeProduct();

        $response = $this->getJson('/api/v1/products');

        $response->assertOk()
            ->assertJsonStructure(['data', 'meta' => ['page', 'perPage', 'total', 'pageCount'], 'facets']);
    }

    public function test_products_list_excludes_drafts(): void
    {
        $this->makeProduct(['status' => 'draft']);

        $response = $this->getJson('/api/v1/products');

        $response->assertOk()
            ->assertJsonPath('meta.total', 0);
    }

    public function test_products_list_excludes_wholesale(): void
    {
        $this->makeProduct(['channel' => 'wholesale']);

        $this->getJson('/api/v1/products')
            ->assertJsonPath('meta.total', 0);
    }

    public function test_products_list_filter_by_query(): void
    {
        $this->makeProduct(['name' => 'Camiseta Branca']);
        $this->makeProduct(['name' => 'Calça Preta']);

        $this->getJson('/api/v1/products?q=camiseta')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_products_suggest_returns_names(): void
    {
        $this->makeProduct(['name' => 'Camiseta Pima Essential']);

        $response = $this->getJson('/api/v1/products/suggest?q=camiseta');

        $response->assertOk()
            ->assertJsonStructure(['data'])
            ->assertJsonFragment(['data' => ['Camiseta Pima Essential']]);
    }

    public function test_categories_list_returns_active_categories(): void
    {
        Category::factory()->create(['status' => 'active']);
        Category::factory()->create(['status' => 'inactive']);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_collections_list_returns_active_collections(): void
    {
        Collection::factory()->create(['status' => 'active']);

        $this->getJson('/api/v1/collections')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_category_products_scoped_to_category(): void
    {
        $cat1 = Category::factory()->create(['status' => 'active']);
        $cat2 = Category::factory()->create(['status' => 'active']);

        $p1 = Product::factory()->create(['category_id' => $cat1->id]);
        $v1 = ProductVariant::factory()->create(['product_id' => $p1->id, 'active' => true]);
        InventoryItem::factory()->create(['variant_id' => $v1->id, 'product_id' => $p1->id, 'sku' => $v1->sku]);

        $p2 = Product::factory()->create(['category_id' => $cat2->id]);
        $v2 = ProductVariant::factory()->create(['product_id' => $p2->id, 'active' => true]);
        InventoryItem::factory()->create(['variant_id' => $v2->id, 'product_id' => $p2->id, 'sku' => $v2->sku]);

        $this->getJson("/api/v1/categories/{$cat1->slug}/products")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_category_products_404_for_inactive(): void
    {
        $cat = Category::factory()->create(['status' => 'inactive']);

        $this->getJson("/api/v1/categories/{$cat->slug}/products")
            ->assertStatus(404);
    }

    public function test_collection_products_scoped_to_collection(): void
    {
        $collection = Collection::factory()->create(['status' => 'active']);
        $product = $this->makeProduct();
        $product->collections()->attach($collection->id);

        $this->getJson("/api/v1/collections/{$collection->slug}/products")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }
}

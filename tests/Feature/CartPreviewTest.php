<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CartPreviewTest extends TestCase
{
    use RefreshDatabase;

    private function makeVariant(array $productOverrides = [], int $onHand = 10): array
    {
        $category = Category::factory()->create(['status' => 'active']);
        $product = Product::factory()->create(array_merge(['category_id' => $category->id], $productOverrides));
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
            'on_hand' => $onHand,
            'reserved' => 0,
        ]);

        return compact('category', 'product', 'variant');
    }

    public function test_preview_returns_priced_lines(): void
    {
        ['variant' => $variant] = $this->makeVariant(['price_cents' => 9900]);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 2]],
        ])->assertOk()
            ->assertJsonPath('data.subtotalCents', 19800)
            ->assertJsonPath('data.blockingIssues', false)
            ->assertJsonCount(1, 'data.lines');
    }

    public function test_preview_marks_removed_for_draft_product(): void
    {
        ['variant' => $variant] = $this->makeVariant(['status' => 'draft']);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
        ])->assertOk()
            ->assertJsonPath('data.blockingIssues', true)
            ->assertJsonPath('data.issues.0.type', 'removed');
    }

    public function test_preview_marks_unavailable_for_zero_stock(): void
    {
        ['variant' => $variant] = $this->makeVariant(onHand: 0);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
        ])->assertOk()
            ->assertJsonPath('data.blockingIssues', true)
            ->assertJsonPath('data.issues.0.type', 'unavailable');
    }

    public function test_preview_reduces_qty_when_requested_exceeds_stock(): void
    {
        ['variant' => $variant] = $this->makeVariant(onHand: 3);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 10]],
        ])->assertOk()
            ->assertJsonPath('data.blockingIssues', true)
            ->assertJsonPath('data.issues.0.type', 'qty_reduced')
            ->assertJsonPath('data.issues.0.newQty', 3);
    }

    public function test_preview_marks_price_changed_non_blocking(): void
    {
        ['variant' => $variant] = $this->makeVariant(['price_cents' => 9900]);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1, 'seenPriceCents' => 12000]],
        ])->assertOk()
            ->assertJsonPath('data.blockingIssues', false)
            ->assertJsonPath('data.issues.0.type', 'price_changed');
    }

    public function test_preview_applies_percent_coupon(): void
    {
        ['variant' => $variant] = $this->makeVariant(['price_cents' => 10000]);
        Coupon::factory()->create([
            'code' => 'SAVE10',
            'type' => 'percent',
            'value' => 10,
        ]);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
            'couponCode' => 'SAVE10',
        ])->assertOk()
            ->assertJsonPath('data.discountCents', 1000)
            ->assertJsonPath('data.coupon.code', 'SAVE10')
            ->assertJsonPath('data.couponError', null);
    }

    public function test_preview_returns_coupon_error_not_422(): void
    {
        ['variant' => $variant] = $this->makeVariant();

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
            'couponCode' => 'INVALID99',
        ])->assertOk()
            ->assertJsonPath('data.couponError', 'Cupom inválido ou inativo.')
            ->assertJsonPath('data.coupon', null);
    }

    public function test_preview_computes_pix_discount(): void
    {
        ['variant' => $variant] = $this->makeVariant(['price_cents' => 16990]);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
        ])->assertOk()
            ->assertJsonPath('data.pixDiscountCents', 850); // round(16990 * 5 / 100) = 850
    }
}

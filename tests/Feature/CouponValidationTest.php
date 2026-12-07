<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CouponValidationTest extends TestCase
{
    use RefreshDatabase;

    private function makeVariant(array $productOverrides = [], int $onHand = 10): array
    {
        $category = Category::factory()->create(['status' => 'active']);
        $product = Product::factory()->create(array_merge(['category_id' => $category->id, 'price_cents' => 10000], $productOverrides));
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

    public function test_inactive_coupon_returns_error(): void
    {
        ['variant' => $variant] = $this->makeVariant();
        Coupon::factory()->create(['code' => 'INACTIVE1', 'status' => 'inactive']);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
            'couponCode' => 'INACTIVE1',
        ])->assertOk()
            ->assertJsonPath('data.couponError', 'Cupom inválido ou inativo.');
    }

    public function test_expired_coupon_returns_error(): void
    {
        ['variant' => $variant] = $this->makeVariant();
        Coupon::factory()->expired()->create(['code' => 'EXPIRED1']);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
            'couponCode' => 'EXPIRED1',
        ])->assertOk()
            ->assertJsonPath('data.couponError', 'Este cupom expirou.');
    }

    public function test_min_subtotal_not_met(): void
    {
        ['variant' => $variant] = $this->makeVariant(['price_cents' => 5000]);
        Coupon::factory()->create(['code' => 'MIN200', 'min_subtotal_cents' => 20000]);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
            'couponCode' => 'MIN200',
        ])->assertOk()
            ->assertJsonPath('data.couponError', 'Cupom válido para compras a partir de R$ 200,00.');
    }

    public function test_usage_limit_reached(): void
    {
        ['variant' => $variant] = $this->makeVariant();
        $coupon = Coupon::factory()->create(['code' => 'MAXUSE1', 'usage_limit' => 1]);
        DB::table('coupon_usages')->insert([
            'id' => Str::uuid(),
            'coupon_id' => $coupon->id,
            'code' => 'MAXUSE1',
            'customer_key' => 'other@test.com',
            'discount_cents' => 1000,
            'status' => 'confirmed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
            'couponCode' => 'MAXUSE1',
        ])->assertOk()
            ->assertJsonPath('data.couponError', 'Este cupom atingiu o limite de usos.');
    }

    public function test_percent_coupon_applies_per_line(): void
    {
        ['variant' => $variant] = $this->makeVariant(['price_cents' => 10000]);
        Coupon::factory()->create(['code' => 'PCT20', 'type' => 'percent', 'value' => 20]);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 2]],
            'couponCode' => 'PCT20',
        ])->assertOk()
            ->assertJsonPath('data.discountCents', 4000); // 20% of 20000
    }

    public function test_free_shipping_coupon(): void
    {
        ['variant' => $variant] = $this->makeVariant();
        Coupon::factory()->freeShipping()->create(['code' => 'FREESHIP']);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
            'couponCode' => 'FREESHIP',
            'zip' => '01310100',
            'shippingMethod' => 'pac',
        ])->assertOk()
            ->assertJsonPath('data.discountCents', 0)
            ->assertJsonPath('data.shippingCents', 0)
            ->assertJsonPath('data.freeShipping', true)
            ->assertJsonPath('data.coupon.freeShipping', true);
    }

    public function test_coupon_not_combinable_with_promotions(): void
    {
        $category = Category::factory()->create(['status' => 'active']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'price_cents' => 10000,
            'promotion_price_cents' => 8000,
            'promotion_starts_at' => now()->subDay(),
            'promotion_ends_at' => now()->addDay(),
        ]);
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
            'on_hand' => 5,
            'reserved' => 0,
        ]);

        Coupon::factory()->create([
            'code' => 'NOPROMO',
            'type' => 'percent',
            'value' => 10,
            'combinable_with_promotions' => false,
        ]);

        $this->postJson('/api/v1/cart/preview', [
            'lines' => [['variantId' => $variant->id, 'qty' => 1]],
            'couponCode' => 'NOPROMO',
        ])->assertOk()
            ->assertJsonPath('data.couponError', 'Este cupom não vale para produtos em promoção.');
    }
}

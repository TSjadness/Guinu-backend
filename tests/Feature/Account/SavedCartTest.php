<?php

namespace Tests\Feature\Account;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SavedCartTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsCustomer(): array
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        $token = $user->createToken('api')->plainTextToken;

        return [$user, $customer, $token];
    }

    public function test_returns_empty_cart(): void
    {
        [, , $token] = $this->actingAsCustomer();

        $this->withToken($token)
            ->getJson('/api/v1/account/cart')
            ->assertOk()
            ->assertJsonPath('data.lines', [])
            ->assertJsonPath('data.couponCode', null);
    }

    public function test_saves_cart(): void
    {
        [, $customer, $token] = $this->actingAsCustomer();
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);

        $this->withToken($token)->putJson('/api/v1/account/cart', [
            'couponCode' => 'PROMO10',
            'lines' => [[
                'variantId' => $variant->id,
                'productId' => $product->id,
                'qty' => 2,
                'seenPriceCents' => 9900,
            ]],
        ])->assertOk()
            ->assertJsonPath('data.couponCode', 'PROMO10')
            ->assertJsonCount(1, 'data.lines');
    }

    public function test_merges_cart(): void
    {
        [, $customer, $token] = $this->actingAsCustomer();
        $product = Product::factory()->create();
        $v1 = ProductVariant::factory()->create(['product_id' => $product->id, 'color_code' => 'white', 'size' => 'P']);
        $v2 = ProductVariant::factory()->create(['product_id' => $product->id, 'color_code' => 'black', 'size' => 'M']);

        // Save one item first
        $this->withToken($token)->putJson('/api/v1/account/cart', [
            'lines' => [['variantId' => $v1->id, 'productId' => $product->id, 'qty' => 1]],
        ]);

        // Merge another
        $this->withToken($token)->postJson('/api/v1/account/cart/merge', [
            'lines' => [['variantId' => $v2->id, 'productId' => $product->id, 'qty' => 3]],
        ])->assertOk()
            ->assertJsonCount(2, 'data.lines');
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/account/cart')->assertStatus(401);
    }
}

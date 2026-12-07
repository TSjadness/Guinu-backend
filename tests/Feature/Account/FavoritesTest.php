<?php

namespace Tests\Feature\Account;

use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FavoritesTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsCustomer(): array
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        $token = $user->createToken('api')->plainTextToken;

        return [$user, $customer, $token];
    }

    public function test_returns_empty_favorites(): void
    {
        [, , $token] = $this->actingAsCustomer();

        $this->withToken($token)
            ->getJson('/api/v1/account/favorites')
            ->assertOk()
            ->assertJsonPath('data.productIds', []);
    }

    public function test_saves_favorites(): void
    {
        [, $customer, $token] = $this->actingAsCustomer();
        $products = Product::factory()->count(2)->create();

        $this->withToken($token)
            ->putJson('/api/v1/account/favorites', ['productIds' => $products->pluck('id')->toArray()])
            ->assertOk();

        $this->assertCount(2, $customer->favoriteProducts);
    }

    public function test_merges_favorites(): void
    {
        [, $customer, $token] = $this->actingAsCustomer();
        $p1 = Product::factory()->create();
        $p2 = Product::factory()->create();

        $customer->favoriteProducts()->attach($p1->id);

        $this->withToken($token)
            ->postJson('/api/v1/account/favorites/merge', ['productIds' => [$p2->id]])
            ->assertOk()
            ->assertJsonCount(2, 'data.productIds');
    }
}

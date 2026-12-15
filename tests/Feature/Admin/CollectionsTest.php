<?php

namespace Tests\Feature\Admin;

use App\Models\Collection;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionsTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_index_returns_product_ids_and_count(): void
    {
        $collection = Collection::factory()->create();
        $product = Product::factory()->create();
        $collection->products()->attach($product->id);

        $this->withToken($this->adminToken())
            ->getJson('/api/v1/admin/collections')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'slug', 'status', 'productCount', 'productIds']]])
            ->assertJsonPath('data.0.productCount', 1)
            ->assertJsonPath('data.0.productIds.0', $product->id);
    }

    public function test_creates_updates_and_deletes_collection_with_products(): void
    {
        $token = $this->adminToken();
        $product = Product::factory()->create();

        $id = $this->withToken($token)
            ->postJson('/api/v1/admin/collections', [
                'name' => 'Verão 2026',
                'sortOrder' => 1,
                'status' => 'active',
                'productIds' => [$product->id],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.slug', 'verao-2026')
            ->assertJsonPath('data.productCount', 1)
            ->json('data.id');

        $this->assertDatabaseHas('collection_product', ['collection_id' => $id, 'product_id' => $product->id]);

        $this->withToken($token)
            ->putJson("/api/v1/admin/collections/{$id}", ['name' => 'Verão', 'productIds' => []])
            ->assertOk()
            ->assertJsonPath('data.productCount', 0);

        $this->assertDatabaseMissing('collection_product', ['collection_id' => $id]);

        $this->withToken($token)->deleteJson("/api/v1/admin/collections/{$id}")->assertStatus(204);
        $this->assertDatabaseMissing('collections', ['id' => $id]);
    }

    public function test_product_options_excludes_inactive(): void
    {
        $token = $this->adminToken();
        Product::factory()->create(['status' => 'active', 'name' => 'Ativo']);
        Product::factory()->create(['status' => 'inactive', 'name' => 'Inativo']);

        $response = $this->withToken($token)
            ->getJson('/api/v1/admin/collections/product-options')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'skuBase', 'status']]]);

        $names = collect($response->json('data'))->pluck('name');
        $this->assertTrue($names->contains('Ativo'));
        $this->assertFalse($names->contains('Inativo'));
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/collections')->assertStatus(401);
    }
}

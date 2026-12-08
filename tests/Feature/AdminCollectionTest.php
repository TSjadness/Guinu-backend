<?php

namespace Tests\Feature;

use App\Models\Collection;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCollectionTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_collections(): void
    {
        Collection::factory()->count(3)->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/collections')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_admin_can_show_collection(): void
    {
        $collection = Collection::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson("/api/v1/admin/collections/{$collection->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $collection->id);
    }

    public function test_admin_can_create_collection(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/collections', [
                'name' => 'Verão 2027',
                'status' => 'active',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Verão 2027');
    }

    public function test_admin_can_update_collection(): void
    {
        $collection = Collection::factory()->create(['name' => 'Antiga']);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/collections/{$collection->id}", ['name' => 'Nova'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nova');
    }

    public function test_slug_redirect_created_on_rename(): void
    {
        $collection = Collection::factory()->create(['name' => 'Old Name', 'slug' => 'old-name']);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/collections/{$collection->id}", ['name' => 'Novo Nome'])
            ->assertOk();

        $this->assertDatabaseHas('slug_redirects', [
            'entity' => 'collection',
            'old_slug' => 'old-name',
            'target_id' => $collection->id,
        ]);
    }

    public function test_admin_can_delete_collection(): void
    {
        $collection = Collection::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->deleteJson("/api/v1/admin/collections/{$collection->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('collections', ['id' => $collection->id]);
    }

    public function test_product_options_returns_list(): void
    {
        Product::factory()->count(2)->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/collections/product-options')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_unauthenticated_cannot_access_admin_collections(): void
    {
        $this->getJson('/api/v1/admin/collections')->assertUnauthorized();
    }
}

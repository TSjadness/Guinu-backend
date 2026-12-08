<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCategoryTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_categories(): void
    {
        Category::factory()->count(3)->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/categories')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_admin_can_show_category(): void
    {
        $category = Category::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson("/api/v1/admin/categories/{$category->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $category->id);
    }

    public function test_admin_can_create_category(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/categories', [
                'name' => 'Nova Categoria',
                'status' => 'active',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Nova Categoria');

        $this->assertDatabaseHas('categories', ['name' => 'Nova Categoria']);
    }

    public function test_admin_can_update_category(): void
    {
        $category = Category::factory()->create(['name' => 'Antiga']);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/categories/{$category->id}", ['name' => 'Nova'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nova');
    }

    public function test_slug_redirect_created_on_rename(): void
    {
        $category = Category::factory()->create(['name' => 'Original Name', 'slug' => 'original-name']);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/categories/{$category->id}", ['name' => 'Novo Nome'])
            ->assertOk();

        $this->assertDatabaseHas('slug_redirects', [
            'entity' => 'category',
            'old_slug' => 'original-name',
            'target_id' => $category->id,
        ]);
    }

    public function test_admin_can_delete_category(): void
    {
        $category = Category::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->deleteJson("/api/v1/admin/categories/{$category->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_cannot_delete_category_with_products(): void
    {
        $category = Category::factory()->create();
        Product::factory()->create(['category_id' => $category->id]);

        $this->actingAs($this->admin(), 'sanctum')
            ->deleteJson("/api/v1/admin/categories/{$category->id}")
            ->assertStatus(409); // CONFLICT
    }

    public function test_admin_can_apply_subcategories(): void
    {
        $parent = Category::factory()->create();
        $child = Category::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/categories/{$parent->id}/subcategories", [
                'subcategoryIds' => [$child->id],
            ])
            ->assertOk();

        $this->assertDatabaseHas('categories', ['id' => $child->id, 'parent_id' => $parent->id]);
    }

    public function test_unauthenticated_cannot_access_admin_categories(): void
    {
        $this->getJson('/api/v1/admin/categories')->assertUnauthorized();
    }
}

<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoriesTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_index_returns_tree_with_product_count(): void
    {
        $root = Category::factory()->create(['name' => 'Camisetas', 'sort_order' => 1]);
        Category::factory()->create(['name' => 'Manga longa', 'parent_id' => $root->id, 'sort_order' => 1]);
        Product::factory()->create(['category_id' => $root->id]);

        $this->withToken($this->adminToken())
            ->getJson('/api/v1/admin/categories')
            ->assertOk()
            ->assertJsonStructure(['data' => [['id', 'name', 'slug', 'status', 'productCount', 'children' => [['id', 'name', 'productCount']]]]])
            ->assertJsonPath('data.0.productCount', 1)
            ->assertJsonPath('data.0.children.0.name', 'Manga longa');
    }

    public function test_creates_updates_and_deletes_category(): void
    {
        $token = $this->adminToken();

        $id = $this->withToken($token)
            ->postJson('/api/v1/admin/categories', ['name' => 'Acessórios', 'sortOrder' => 5, 'status' => 'active'])
            ->assertStatus(201)
            ->assertJsonPath('data.slug', 'acessorios')
            ->json('data.id');

        $this->withToken($token)
            ->putJson("/api/v1/admin/categories/{$id}", ['name' => 'Acessórios & Bolsas'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Acessórios & Bolsas');

        $this->withToken($token)->deleteJson("/api/v1/admin/categories/{$id}")->assertStatus(204);
        $this->assertDatabaseMissing('categories', ['id' => $id]);
    }

    public function test_cannot_delete_category_with_products(): void
    {
        $token = $this->adminToken();
        $category = Category::factory()->create();
        Product::factory()->create(['category_id' => $category->id]);

        $this->withToken($token)->deleteJson("/api/v1/admin/categories/{$category->id}")->assertStatus(409);
        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_apply_subcategories_sets_parent(): void
    {
        $token = $this->adminToken();
        $parent = Category::factory()->create();
        $child = Category::factory()->create();

        $this->withToken($token)
            ->putJson("/api/v1/admin/categories/{$parent->id}/subcategories", ['subcategoryIds' => [$child->id]])
            ->assertOk();

        $this->assertDatabaseHas('categories', ['id' => $child->id, 'parent_id' => $parent->id]);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/categories')->assertStatus(401);
    }
}

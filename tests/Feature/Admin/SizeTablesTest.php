<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Product;
use App\Models\SizeTable;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SizeTablesTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_index_lists_tables_with_counts(): void
    {
        $table = SizeTable::factory()->create(['name' => 'Camisetas']);
        Product::factory()->create(['size_table_id' => $table->id]);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/size-tables')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Camisetas')
            ->assertJsonPath('data.0.productsCount', 1)
            ->assertJsonPath('data.0.categoryCount', 0);
    }

    public function test_show_returns_full_table(): void
    {
        $table = SizeTable::factory()->create();

        $this->withToken($this->adminToken())->getJson("/api/v1/admin/size-tables/{$table->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $table->id)
            ->assertJsonPath('data.columns.0.key', 'torax')
            ->assertJsonPath('data.rows.0.size', 'M');
    }

    public function test_store_creates_table_with_categories(): void
    {
        $category = Category::factory()->create();

        $response = $this->withToken($this->adminToken())->postJson('/api/v1/admin/size-tables', [
            'name' => 'Calças',
            'garmentType' => 'bottom',
            'status' => 'active',
            'columns' => [['key' => 'cintura', 'label' => 'Cintura']],
            'rows' => [['size' => 'M', 'values' => ['cintura' => 70]]],
            'categoryIds' => [$category->id],
            'fitRule' => ['enabled' => false, 'bodyRanges' => [], 'easeCm' => ['slim' => 0, 'regular' => 2, 'loose' => 4]],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Calças')
            ->assertJsonPath('data.categoryIds.0', $category->id);
    }

    public function test_update_changes_table(): void
    {
        $table = SizeTable::factory()->create(['name' => 'Antiga']);

        $this->withToken($this->adminToken())
            ->putJson("/api/v1/admin/size-tables/{$table->id}", ['name' => 'Atualizada'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Atualizada');
    }

    public function test_set_status(): void
    {
        $table = SizeTable::factory()->create(['status' => 'active']);

        $this->withToken($this->adminToken())
            ->patchJson("/api/v1/admin/size-tables/{$table->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_duplicate_creates_inactive_copy(): void
    {
        $table = SizeTable::factory()->create(['name' => 'Base', 'status' => 'active']);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/size-tables/{$table->id}/duplicate")
            ->assertCreated()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertSame(2, SizeTable::count());
    }

    public function test_destroy_unused_table(): void
    {
        $table = SizeTable::factory()->create();

        $this->withToken($this->adminToken())
            ->deleteJson("/api/v1/admin/size-tables/{$table->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('size_tables', ['id' => $table->id]);
    }

    public function test_index_requires_admin(): void
    {
        $this->getJson('/api/v1/admin/size-tables')->assertUnauthorized();
    }
}

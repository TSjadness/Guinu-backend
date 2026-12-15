<?php

namespace Tests\Feature\Admin;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CouponsTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_index_lists_coupons_with_usage_and_state(): void
    {
        $coupon = Coupon::factory()->create(['code' => 'PROMO10']);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/coupons')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'PROMO10')
            ->assertJsonPath('data.0.state', 'active')
            ->assertJsonPath('data.0.discountedCents', 0)
            ->assertJsonPath('data.0.usage.total', 0);
    }

    public function test_store_creates_coupon_with_scope(): void
    {
        $category = Category::factory()->create();

        $response = $this->withToken($this->adminToken())->postJson('/api/v1/admin/coupons', [
            'name' => 'Cupom Verão',
            'code' => 'verao15',
            'type' => 'percent',
            'value' => 15,
            'status' => 'active',
            'categoryIds' => [$category->id],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.code', 'VERAO15')
            ->assertJsonPath('data.categoryIds.0', $category->id);

        $this->assertDatabaseHas('coupons', ['code' => 'VERAO15']);
    }

    public function test_update_changes_coupon(): void
    {
        $coupon = Coupon::factory()->create(['value' => 10]);

        $this->withToken($this->adminToken())
            ->putJson("/api/v1/admin/coupons/{$coupon->id}", ['name' => 'Novo', 'type' => 'percent', 'value' => 25])
            ->assertOk()
            ->assertJsonPath('data.value', 25);

        $this->assertSame(25, $coupon->fresh()->value);
    }

    public function test_set_status_toggles(): void
    {
        $coupon = Coupon::factory()->create(['status' => 'active']);

        $this->withToken($this->adminToken())
            ->patchJson("/api/v1/admin/coupons/{$coupon->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_destroy_removes_unused_coupon(): void
    {
        $coupon = Coupon::factory()->create();

        $this->withToken($this->adminToken())
            ->deleteJson("/api/v1/admin/coupons/{$coupon->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('coupons', ['id' => $coupon->id]);
    }

    public function test_scope_options_returns_hierarchy_fields(): void
    {
        Category::factory()->create(['rule' => 'new_arrivals']);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/coupons/scope-options')
            ->assertOk()
            ->assertJsonStructure(['data' => ['categories' => [['id', 'name', 'parentId', 'rule', 'sortOrder']], 'collections', 'products']]);
    }

    public function test_index_requires_admin(): void
    {
        $this->getJson('/api/v1/admin/coupons')->assertUnauthorized();
    }
}

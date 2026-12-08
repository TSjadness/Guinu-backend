<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCouponTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_coupons(): void
    {
        Coupon::factory()->count(3)->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/coupons')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_admin_can_show_coupon(): void
    {
        $coupon = Coupon::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson("/api/v1/admin/coupons/{$coupon->id}")
            ->assertOk()
            ->assertJsonPath('data.code', $coupon->code);
    }

    public function test_admin_can_create_percent_coupon(): void
    {
        $payload = [
            'code' => 'TESTE10',
            'name' => 'Desconto 10%',
            'type' => 'percent',
            'value' => 10,
            'channel' => 'retail',
            'minSubtotalCents' => 0,
            'combinableWithPromotions' => false,
            'status' => 'active',
        ];

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/coupons', $payload)
            ->assertCreated()
            ->assertJsonPath('data.code', 'TESTE10');

        $this->assertDatabaseHas('coupons', ['code' => 'TESTE10']);
    }

    public function test_coupon_code_uppercased(): void
    {
        $payload = [
            'code' => 'minusculo',
            'name' => 'Teste',
            'type' => 'percent',
            'value' => 5,
            'channel' => 'retail',
            'minSubtotalCents' => 0,
            'combinableWithPromotions' => false,
            'status' => 'active',
        ];

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/coupons', $payload)
            ->assertCreated();

        $this->assertDatabaseHas('coupons', ['code' => 'MINUSCULO']);
    }

    public function test_admin_can_update_coupon(): void
    {
        $coupon = Coupon::factory()->create(['name' => 'Antigo']);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/coupons/{$coupon->id}", ['name' => 'Novo Nome'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Novo Nome');
    }

    public function test_admin_can_set_coupon_status(): void
    {
        $coupon = Coupon::factory()->create(['status' => 'active']);

        $this->actingAs($this->admin(), 'sanctum')
            ->patchJson("/api/v1/admin/coupons/{$coupon->id}/status", ['status' => 'inactive'])
            ->assertOk();

        $this->assertDatabaseHas('coupons', ['id' => $coupon->id, 'status' => 'inactive']);
    }

    public function test_admin_can_delete_unused_coupon(): void
    {
        $coupon = Coupon::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->deleteJson("/api/v1/admin/coupons/{$coupon->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('coupons', ['id' => $coupon->id]);
    }

    public function test_cannot_create_duplicate_coupon_code(): void
    {
        Coupon::factory()->create(['code' => 'EXISTENTE']);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/coupons', [
                'code' => 'EXISTENTE',
                'name' => 'Outro',
                'type' => 'percent',
                'value' => 5,
                'channel' => 'retail',
                'minSubtotalCents' => 0,
                'combinableWithPromotions' => false,
                'status' => 'active',
            ])
            ->assertStatus(409); // CONFLICT — code already in use
    }

    public function test_unauthenticated_cannot_access_admin_coupons(): void
    {
        $this->getJson('/api/v1/admin/coupons')->assertUnauthorized();
    }
}

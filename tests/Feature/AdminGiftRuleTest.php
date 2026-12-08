<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\GiftRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminGiftRuleTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_gift_rules(): void
    {
        GiftRule::factory()->count(2)->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/gift-rules')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_admin_can_show_gift_rule(): void
    {
        $rule = GiftRule::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson("/api/v1/admin/gift-rules/{$rule->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $rule->id);
    }

    public function test_admin_can_create_gift_rule(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/gift-rules', [
                'name' => 'Brinde VIP',
                'gift' => 'Meia exclusiva',
                'minOrders' => 2,
                'minPurchaseCents' => 25000,
                'messageSubject' => 'Um presente para você, {nome}',
                'messageBody' => 'Olá, {nome}! Ganhe: {brinde}.',
                'status' => 'active',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Brinde VIP');

        $this->assertDatabaseHas('gift_rules', ['name' => 'Brinde VIP']);
    }

    public function test_admin_can_update_gift_rule(): void
    {
        $rule = GiftRule::factory()->create(['name' => 'Antigo']);

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/gift-rules/{$rule->id}", ['name' => 'Novo Nome'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Novo Nome');
    }

    public function test_admin_can_set_gift_rule_status(): void
    {
        $rule = GiftRule::factory()->create(['status' => 'active']);

        $this->actingAs($this->admin(), 'sanctum')
            ->patchJson("/api/v1/admin/gift-rules/{$rule->id}/status", ['status' => 'inactive'])
            ->assertOk();

        $this->assertDatabaseHas('gift_rules', ['id' => $rule->id, 'status' => 'inactive']);
    }

    public function test_admin_can_delete_gift_rule(): void
    {
        $rule = GiftRule::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->deleteJson("/api/v1/admin/gift-rules/{$rule->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('gift_rules', ['id' => $rule->id]);
    }

    public function test_admin_can_dispatch_gift_rule(): void
    {
        Mail::fake();

        // Create rule with min 2 orders
        $rule = GiftRule::factory()->create(['min_orders' => 2]);

        // Create eligible customers (>= 2 orders)
        Customer::factory()->count(2)->create(['stats_orders_count' => 3, 'status' => 'active']);
        // Create non-eligible
        Customer::factory()->create(['stats_orders_count' => 1, 'status' => 'active']);

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/gift-rules/{$rule->id}/dispatch")
            ->assertOk();

        $this->assertEquals(2, $response->json('data.sent'));

        // Second dispatch should send 0 (already notified)
        $response2 = $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/gift-rules/{$rule->id}/dispatch")
            ->assertOk();

        $this->assertEquals(0, $response2->json('data.sent'));
    }

    public function test_unauthenticated_cannot_access_gift_rules(): void
    {
        $this->getJson('/api/v1/admin/gift-rules')->assertUnauthorized();
    }
}

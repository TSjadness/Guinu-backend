<?php

namespace Tests\Feature\Admin;

use App\Models\Customer;
use App\Models\GiftRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GiftRulesTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_index_lists_rules_with_eligibility(): void
    {
        $rule = GiftRule::factory()->create(['min_orders' => 2]);
        Customer::factory()->create(['stats_orders_count' => 5, 'status' => 'active']);
        Customer::factory()->create(['stats_orders_count' => 1, 'status' => 'active']);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/gift-rules')
            ->assertOk()
            ->assertJsonPath('data.0.id', $rule->id)
            ->assertJsonPath('data.0.eligibleCount', 1)
            ->assertJsonPath('data.0.pendingCount', 1)
            ->assertJsonPath('data.0.effectiveMinOrders', 2);
    }

    public function test_store_creates_rule(): void
    {
        $response = $this->withToken($this->adminToken())->postJson('/api/v1/admin/gift-rules', [
            'name' => 'Fidelidade',
            'gift' => 'Meia exclusiva',
            'minOrders' => 3,
            'minPurchaseCents' => 10000,
            'messageSubject' => 'Presente para {nome}',
            'messageBody' => 'Você ganhou {brinde}!',
            'status' => 'active',
        ]);

        $response->assertCreated()->assertJsonPath('data.gift', 'Meia exclusiva');
        $this->assertDatabaseHas('gift_rules', ['name' => 'Fidelidade']);
    }

    public function test_update_changes_rule(): void
    {
        $rule = GiftRule::factory()->create(['gift' => 'Antigo']);

        $this->withToken($this->adminToken())
            ->putJson("/api/v1/admin/gift-rules/{$rule->id}", ['gift' => 'Novo brinde'])
            ->assertOk()
            ->assertJsonPath('data.gift', 'Novo brinde');
    }

    public function test_set_status(): void
    {
        $rule = GiftRule::factory()->create(['status' => 'active']);

        $this->withToken($this->adminToken())
            ->patchJson("/api/v1/admin/gift-rules/{$rule->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_destroy(): void
    {
        $rule = GiftRule::factory()->create();

        $this->withToken($this->adminToken())
            ->deleteJson("/api/v1/admin/gift-rules/{$rule->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('gift_rules', ['id' => $rule->id]);
    }

    public function test_dispatch_sends_to_eligible_customers(): void
    {
        $rule = GiftRule::factory()->create(['min_orders' => 2, 'status' => 'active']);
        Customer::factory()->create(['stats_orders_count' => 5, 'status' => 'active']);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/gift-rules/{$rule->id}/dispatch")
            ->assertOk()
            ->assertJsonPath('data.sent', 1);

        $this->assertDatabaseHas('gift_rule_notified', ['gift_rule_id' => $rule->id]);
    }

    public function test_index_requires_admin(): void
    {
        $this->getJson('/api/v1/admin/gift-rules')->assertUnauthorized();
    }
}

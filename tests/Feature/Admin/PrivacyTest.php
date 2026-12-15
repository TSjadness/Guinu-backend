<?php

namespace Tests\Feature\Admin;

use App\Models\Address;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_index_lists_pending_and_anonymized_with_counts(): void
    {
        $pending = Customer::factory()->create(['data_deletion_requested_at' => now()]);
        Order::factory()->forCustomer($pending)->create(['status' => 'awaiting_payment']);
        Customer::factory()->create(['anonymized_at' => now()->subDay()]);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/privacy-requests')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.openOrders', 1)
            ->assertJsonPath('data.0.ordersCount', 1)
            ->assertJsonPath('data.0.hasAccount', true);
    }

    public function test_anonymize_blocks_open_orders(): void
    {
        $customer = Customer::factory()->create(['data_deletion_requested_at' => now()]);
        Order::factory()->forCustomer($customer)->create(['status' => 'in_preparation']);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/privacy-requests/{$customer->id}/anonymize")
            ->assertStatus(422);
    }

    public function test_anonymize_succeeds_and_cleans_data(): void
    {
        $customer = Customer::factory()->create(['data_deletion_requested_at' => now(), 'name' => 'Maria']);
        Order::factory()->forCustomer($customer)->create(['status' => 'delivered']);
        Address::factory()->create(['customer_id' => $customer->id]);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/privacy-requests/{$customer->id}/anonymize")
            ->assertNoContent();

        $customer->refresh();
        $this->assertNotNull($customer->anonymized_at);
        $this->assertSame('Cliente anonimizado', $customer->name);
        $this->assertDatabaseMissing('addresses', ['customer_id' => $customer->id]);
    }

    public function test_anonymize_requires_prior_request(): void
    {
        $customer = Customer::factory()->create(['data_deletion_requested_at' => null]);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/privacy-requests/{$customer->id}/anonymize")
            ->assertStatus(422);
    }

    public function test_decline_clears_request(): void
    {
        $customer = Customer::factory()->create(['data_deletion_requested_at' => now(), 'data_deletion_reason' => 'x']);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/privacy-requests/{$customer->id}/decline", ['reason' => 'Pendência fiscal em aberto.'])
            ->assertNoContent();

        $this->assertNull($customer->fresh()->data_deletion_requested_at);
    }

    public function test_requires_customers_permission(): void
    {
        $token = User::factory()->staff()->create(['permissions' => []])->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/admin/privacy-requests')->assertForbidden();
    }
}

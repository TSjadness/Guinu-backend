<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCustomerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_customers(): void
    {
        Customer::factory()->count(3)->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/customers')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta']);
    }

    public function test_admin_can_filter_customers_by_status(): void
    {
        Customer::factory()->create(['status' => 'active']);
        Customer::factory()->create(['status' => 'inactive']);

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/customers?status=active')
            ->assertOk();

        $this->assertCount(1, $response->json('data'));
    }

    public function test_admin_can_show_customer(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson("/api/v1/admin/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonPath('data.email', $customer->email);
    }

    public function test_admin_can_save_customer_notes(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->patchJson("/api/v1/admin/customers/{$customer->id}/notes", ['notes' => 'Cliente VIP'])
            ->assertOk();

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'notes' => 'Cliente VIP']);
    }

    public function test_admin_can_set_customer_status(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->actingAs($this->admin(), 'sanctum')
            ->patchJson("/api/v1/admin/customers/{$customer->id}/status", ['status' => 'inactive'])
            ->assertOk();

        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'status' => 'inactive']);
    }

    public function test_invalid_status_rejected(): void
    {
        $customer = Customer::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->patchJson("/api/v1/admin/customers/{$customer->id}/status", ['status' => 'blocked'])
            ->assertUnprocessable();
    }

    public function test_unauthenticated_cannot_access_customers(): void
    {
        $this->getJson('/api/v1/admin/customers')->assertUnauthorized();
    }
}

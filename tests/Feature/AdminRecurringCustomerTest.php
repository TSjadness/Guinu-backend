<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminRecurringCustomerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_recurring_customers(): void
    {
        Customer::factory()->create(['stats_orders_count' => 3, 'status' => 'active']);
        Customer::factory()->create(['stats_orders_count' => 1, 'status' => 'active']); // below threshold

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/recurring-customers')
            ->assertOk();

        // Default min is 2, so only the customer with 3 orders qualifies
        $this->assertCount(1, $response->json('data'));
    }

    public function test_admin_can_show_recurring_customer(): void
    {
        $customer = Customer::factory()->create(['stats_orders_count' => 5, 'status' => 'active']);

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson("/api/v1/admin/recurring-customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $customer->id);
    }

    public function test_admin_can_update_recurring_settings(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/admin/recurring-customers/settings', ['minOrders' => 3])
            ->assertNoContent();

        $row = DB::table('app_settings')->where('key', 'recurringMinOrders')->first();
        $this->assertEquals('3', $row->value);
    }

    public function test_invalid_min_orders_rejected(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/admin/recurring-customers/settings', ['minOrders' => 0])
            ->assertUnprocessable();
    }

    public function test_unauthenticated_cannot_access_recurring_customers(): void
    {
        $this->getJson('/api/v1/admin/recurring-customers')->assertUnauthorized();
    }
}

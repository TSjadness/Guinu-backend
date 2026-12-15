<?php

namespace Tests\Feature\Admin;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomersTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    private function orderWithItem(Customer $customer, int $qty = 2): Order
    {
        $order = Order::factory()->create(['customer_id' => $customer->id, 'status' => 'delivered']);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => Str::uuid()->toString(),
            'variant_id' => Str::uuid()->toString(),
            'product_name' => 'Camiseta',
            'sku' => 'SKU-1',
            'color_name' => 'Preto',
            'size' => 'M',
            'qty' => $qty,
            'unit_price_cents' => 5000,
            'list_price_cents' => 5000,
            'total_cents' => 5000 * $qty,
        ]);

        return $order;
    }

    public function test_index_lists_customers(): void
    {
        $customer = Customer::factory()->create();

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/customers')
            ->assertOk()
            ->assertJsonPath('data.0.id', $customer->id)
            ->assertJsonPath('data.0.email', $customer->email);
    }

    public function test_show_returns_detail_with_orders_returns_and_reviews(): void
    {
        $customer = Customer::factory()->create(['stats_orders_count' => 1, 'stats_total_spent_cents' => 10000]);
        $this->orderWithItem($customer, 3);
        Review::factory()->create(['customer_id' => $customer->id, 'title' => 'Ótimo']);

        $response = $this->withToken($this->adminToken())->getJson("/api/v1/admin/customers/{$customer->id}");

        $response->assertOk()
            ->assertJsonPath('data.id', $customer->id)
            ->assertJsonPath('data.hasAccount', true)
            ->assertJsonPath('data.recentOrders.0.itemsCount', 3)
            ->assertJsonPath('data.reviews.0.title', 'Ótimo');
    }

    public function test_save_notes_persists(): void
    {
        $customer = Customer::factory()->create();

        $this->withToken($this->adminToken())
            ->patchJson("/api/v1/admin/customers/{$customer->id}/notes", ['notes' => 'Cliente fiel'])
            ->assertOk();

        $this->assertSame('Cliente fiel', $customer->fresh()->notes);
    }

    public function test_set_status_blocks_customer(): void
    {
        $customer = Customer::factory()->create(['status' => 'active']);

        $this->withToken($this->adminToken())
            ->patchJson("/api/v1/admin/customers/{$customer->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertSame('inactive', $customer->fresh()->status->value);
    }

    public function test_recurring_index_lists_only_frequent_buyers_with_min_orders(): void
    {
        Customer::factory()->create(['stats_orders_count' => 1]);
        $recurring = Customer::factory()->create(['stats_orders_count' => 5, 'stats_total_spent_cents' => 50000]);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/recurring-customers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $recurring->id)
            ->assertJsonPath('meta.minOrders', 2);
    }

    public function test_recurring_show_includes_purchases_with_items(): void
    {
        $customer = Customer::factory()->create(['stats_orders_count' => 3]);
        $this->orderWithItem($customer, 2);

        $this->withToken($this->adminToken())->getJson("/api/v1/admin/recurring-customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.recentOrders.0.items.0.productName', 'Camiseta')
            ->assertJsonPath('data.recentOrders.0.items.0.qty', 2);
    }

    public function test_recurring_settings_updates_min_orders(): void
    {
        $this->withToken($this->adminToken())
            ->putJson('/api/v1/admin/recurring-customers/settings', ['minOrders' => 4])
            ->assertNoContent();

        $this->assertDatabaseHas('app_settings', ['key' => 'recurringMinOrders', 'value' => '4']);
    }

    public function test_index_requires_admin(): void
    {
        $this->getJson('/api/v1/admin/customers')->assertUnauthorized();
    }
}

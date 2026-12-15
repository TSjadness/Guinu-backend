<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrdersTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_index_returns_enriched_rows(): void
    {
        Order::factory()->create(['status' => 'awaiting_payment']);

        $this->withToken($this->adminToken())
            ->getJson('/api/v1/admin/orders')
            ->assertOk()
            ->assertJsonStructure(['data' => [[
                'id', 'number', 'status', 'channel', 'customerName', 'itemsCount',
                'paymentMethod', 'shippingMethod', 'totalCents', 'openRequest',
                'isExchangeReplacement', 'createdAt', 'updatedAt',
            ]], 'meta' => ['currentPage', 'lastPage', 'perPage', 'total']])
            ->assertJsonPath('data.0.itemsCount', 0)
            ->assertJsonPath('data.0.openRequest', null);
    }

    public function test_show_returns_detail_shape(): void
    {
        $order = Order::factory()->create(['status' => 'awaiting_payment']);
        Payment::factory()->create(['order_id' => $order->id]);

        $this->withToken($this->adminToken())
            ->getJson("/api/v1/admin/orders/{$order->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['id', 'number', 'status', 'items', 'payment', 'timeline', 'shipments', 'returns', 'emails', 'targets']])
            ->assertJsonPath('data.id', $order->id);
    }

    public function test_confirm_payment_approves_order(): void
    {
        $order = Order::factory()->create(['status' => 'awaiting_payment']);
        Payment::factory()->create(['order_id' => $order->id, 'status' => 'pending']);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/orders/{$order->id}/confirm-payment")
            ->assertOk()
            ->assertJsonPath('data.status', 'payment_approved');

        $this->assertDatabaseHas('payments', ['order_id' => $order->id, 'status' => 'approved']);
    }

    public function test_ship_requires_tracking_code(): void
    {
        $token = $this->adminToken();
        $order = Order::factory()->create(['status' => 'ready_to_ship']);

        $this->withToken($token)
            ->postJson("/api/v1/admin/orders/{$order->id}/status", ['to' => 'shipped'])
            ->assertStatus(422);

        $this->withToken($token)
            ->postJson("/api/v1/admin/orders/{$order->id}/status", ['to' => 'shipped', 'trackingCode' => 'BR123456789BR'])
            ->assertOk()
            ->assertJsonPath('data.status', 'shipped');

        $this->assertDatabaseHas('shipments', ['order_id' => $order->id, 'tracking_code' => 'BR123456789BR']);
    }

    public function test_composite_cancel_from_in_preparation(): void
    {
        $token = $this->adminToken();
        $order = Order::factory()->create(['status' => 'in_preparation']);

        $this->withToken($token)
            ->postJson("/api/v1/admin/orders/{$order->id}/status", ['to' => 'canceled'])
            ->assertStatus(422);

        $this->withToken($token)
            ->postJson("/api/v1/admin/orders/{$order->id}/status", ['to' => 'canceled', 'reason' => 'Sem estoque'])
            ->assertOk()
            ->assertJsonPath('data.status', 'canceled');

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'canceled', 'cancel_reason' => 'Sem estoque']);
    }

    public function test_add_note_creates_internal_timeline_entry(): void
    {
        $order = Order::factory()->create(['status' => 'awaiting_payment']);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/orders/{$order->id}/notes", ['text' => 'Cliente pediu nota fiscal.'])
            ->assertStatus(201)
            ->assertJsonPath('data.internal', true);

        $this->assertDatabaseHas('order_timeline_entries', ['order_id' => $order->id, 'message' => 'Cliente pediu nota fiscal.', 'internal' => true]);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/orders')->assertStatus(401);
    }
}

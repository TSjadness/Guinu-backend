<?php

namespace Tests\Feature;

use App\Enums\TimelineEventType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderTimelineEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_returns_order_data(): void
    {
        $order = Order::factory()->create();

        $this->getJson("/api/v1/orders/{$order->id}/receipt")
            ->assertOk()
            ->assertJsonPath('data.id', $order->id)
            ->assertJsonPath('data.number', $order->number)
            ->assertJsonStructure(['data' => ['id', 'number', 'status', 'totalCents', 'items', 'timeline']]);
    }

    public function test_receipt_hides_internal_timeline_entries(): void
    {
        $order = Order::factory()->create();

        OrderTimelineEntry::create([
            'order_id' => $order->id,
            'type' => TimelineEventType::Note->value,
            'actor_id' => 'admin-1',
            'actor_name' => 'Admin',
            'message' => 'Nota interna secreta.',
            'internal' => true,
        ]);

        OrderTimelineEntry::create([
            'order_id' => $order->id,
            'type' => TimelineEventType::Created->value,
            'actor_id' => 'guest',
            'actor_name' => 'Cliente',
            'message' => 'Pedido recebido.',
            'internal' => false,
        ]);

        $this->getJson("/api/v1/orders/{$order->id}/receipt")
            ->assertOk()
            ->assertJsonCount(1, 'data.timeline')
            ->assertJsonPath('data.timeline.0.message', 'Pedido recebido.');
    }

    public function test_receipt_returns_404_for_unknown_id(): void
    {
        $this->getJson('/api/v1/orders/00000000-0000-0000-0000-000000000000/receipt')
            ->assertStatus(404);
    }

    public function test_guest_cannot_read_receipt_of_account_order(): void
    {
        $customer = Customer::factory()->create();
        $order = Order::factory()->forCustomer($customer)->create();

        $this->getJson("/api/v1/orders/{$order->id}/receipt")
            ->assertStatus(403);
    }

    public function test_other_customer_cannot_read_receipt_of_account_order(): void
    {
        $owner = Customer::factory()->create();
        $intruder = Customer::factory()->create();
        $order = Order::factory()->forCustomer($owner)->create();

        $this->actingAs($intruder, 'sanctum')
            ->getJson("/api/v1/orders/{$order->id}/receipt")
            ->assertStatus(403);
    }

    public function test_owner_can_read_receipt_of_account_order(): void
    {
        $customer = Customer::factory()->create();
        $order = Order::factory()->forCustomer($customer)->create();

        $this->actingAs($customer, 'sanctum')
            ->getJson("/api/v1/orders/{$order->id}/receipt")
            ->assertOk()
            ->assertJsonPath('data.id', $order->id);
    }
}

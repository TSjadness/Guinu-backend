<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnHistory;
use App\Models\ReturnItem;
use App\Models\ReturnMessage;
use App\Models\ReturnMessagePhoto;
use App\Models\ReturnPhoto;
use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReturnsTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    /**
     * Cria um pedido entregue com um item e uma solicitação ligada a ele.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ReturnRequest, 1: Order, 2: OrderItem}
     */
    private function makeReturn(string $type = 'return', string $status = 'requested', array $attributes = []): array
    {
        $order = Order::factory()->create(['status' => 'delivered', 'paid_at' => now(), 'customer_name' => 'Maria Teste']);
        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => Str::uuid()->toString(),
            'variant_id' => Str::uuid()->toString(),
            'product_name' => 'Camiseta',
            'sku' => 'SKU-1',
            'color_name' => 'Preto',
            'size' => 'M',
            'qty' => 2,
            'unit_price_cents' => 5000,
            'list_price_cents' => 5000,
            'total_cents' => 10000,
        ]);

        $return = ReturnRequest::create(array_merge([
            'order_id' => $order->id,
            'order_number' => $order->number,
            'customer_id' => $order->customer_id,
            'type' => $type,
            'status' => $status,
            'reason' => 'Produto com defeito',
            'details' => 'Costura solta',
            'refund_cents' => 0,
        ], $attributes));

        ReturnItem::create(['return_id' => $return->id, 'order_item_id' => $item->id, 'qty' => 2]);
        ReturnHistory::create(['return_id' => $return->id, 'status' => $status, 'note' => 'Solicitação aberta.', 'actor_name' => 'Maria Teste']);

        return [$return, $order, $item];
    }

    public function test_index_lists_returns_with_counts(): void
    {
        [$return, $order] = $this->makeReturn();
        ReturnPhoto::create(['return_id' => $return->id, 'src' => 'https://x/p.webp']);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/returns')
            ->assertOk()
            ->assertJsonPath('data.0.id', $return->id)
            ->assertJsonPath('data.0.customerName', 'Maria Teste')
            ->assertJsonPath('data.0.unitsCount', 2)
            ->assertJsonPath('data.0.type', 'return')
            ->assertJsonPath('data.0.hasReplacement', false)
            ->assertJsonPath('data.0.customerReplied', false)
            ->assertJsonPath('data.0.photosCount', 1);
    }

    public function test_show_returns_full_detail(): void
    {
        [$return, $order, $item] = $this->makeReturn();
        ReturnPhoto::create(['return_id' => $return->id, 'src' => 'https://x/p.webp']);
        $message = ReturnMessage::create(['return_id' => $return->id, 'from_party' => 'store', 'author_name' => 'Equipe', 'text' => 'Pode enviar foto?', 'requests_info' => true]);
        ReturnMessagePhoto::create(['message_id' => $message->id, 'src' => 'https://x/m.webp']);

        $this->withToken($this->adminToken())->getJson("/api/v1/admin/returns/{$return->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $return->id)
            ->assertJsonPath('data.items.0.orderItemId', $item->id)
            ->assertJsonPath('data.items.0.resellable', true)
            ->assertJsonPath('data.photos.0', 'https://x/p.webp')
            ->assertJsonPath('data.messages.0.fromParty', 'store')
            ->assertJsonPath('data.messages.0.photos.0', 'https://x/m.webp')
            ->assertJsonPath('data.history.0.status', 'requested');
    }

    public function test_approve_sets_reverse_code(): void
    {
        [$return] = $this->makeReturn();

        $this->withToken($this->adminToken())->postJson("/api/v1/admin/returns/{$return->id}/approve", ['note' => 'Aprovado'])
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');

        $this->assertNotNull($return->fresh()->reverse_shipping_code);
    }

    public function test_reject_requires_reason(): void
    {
        [$return] = $this->makeReturn();
        $token = $this->adminToken();

        $this->withToken($token)->postJson("/api/v1/admin/returns/{$return->id}/reject", [])->assertStatus(422);

        $this->withToken($token)->postJson("/api/v1/admin/returns/{$return->id}/reject", ['reason' => 'Fora do prazo de troca'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');
    }

    public function test_receive_then_complete_refunds(): void
    {
        [$return, , $item] = $this->makeReturn(status: 'approved');
        $token = $this->adminToken();

        $this->withToken($token)->postJson("/api/v1/admin/returns/{$return->id}/receive", ['resellable' => [$item->id => false]])
            ->assertOk()
            ->assertJsonPath('data.status', 'received');

        $this->withToken($token)->postJson("/api/v1/admin/returns/{$return->id}/complete")
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');

        $this->assertSame(10000, $return->fresh()->refund_cents);
    }

    public function test_send_message_creates_message(): void
    {
        [$return] = $this->makeReturn();

        $this->withToken($this->adminToken())->postJson("/api/v1/admin/returns/{$return->id}/messages", ['text' => 'Recebemos sua solicitação.'])
            ->assertStatus(201)
            ->assertJsonPath('data.fromParty', 'store');

        $this->assertDatabaseHas('return_messages', ['return_id' => $return->id, 'from_party' => 'store']);
    }

    public function test_create_replacement_for_exchange(): void
    {
        [$return] = $this->makeReturn(type: 'exchange', status: 'received');
        $token = $this->adminToken();

        $id = $this->withToken($token)->postJson("/api/v1/admin/returns/{$return->id}/replacement")
            ->assertStatus(201)
            ->json('data.replacementOrderId');

        $this->assertDatabaseHas('orders', ['id' => $id, 'is_exchange_replacement' => true]);

        // Segunda chamada conflita: já tem reposição.
        $this->withToken($token)->postJson("/api/v1/admin/returns/{$return->id}/replacement")->assertStatus(409);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/returns')->assertStatus(401);
    }
}

<?php

namespace Tests\Feature\Admin;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoicesTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_index_lists_pending_and_issued(): void
    {
        $token = $this->adminToken();
        $order = Order::factory()->create(['status' => 'payment_approved']);

        // Aguardando emissão.
        $this->withToken($token)->getJson('/api/v1/admin/invoices')
            ->assertOk()
            ->assertJsonPath('data.series', '1')
            ->assertJsonPath('data.pending.0.orderId', $order->id);

        // Emite e some de "pending", aparece em "invoices".
        $this->withToken($token)->postJson("/api/v1/admin/orders/{$order->id}/invoice")->assertStatus(201);

        $response = $this->withToken($token)->getJson('/api/v1/admin/invoices')->assertOk();
        $this->assertCount(0, $response->json('data.pending'));
        $this->assertCount(1, $response->json('data.invoices'));
        $this->assertSame($order->id, $response->json('data.invoices.0.orderId'));
    }

    public function test_draft_returns_provisional_number_and_store(): void
    {
        $order = Order::factory()->create(['status' => 'payment_approved']);

        $this->withToken($this->adminToken())
            ->getJson("/api/v1/admin/orders/{$order->id}/invoice-draft?notes=Entrega+combinada")
            ->assertOk()
            ->assertJsonPath('data.draft', true)
            ->assertJsonPath('data.number', 1)
            ->assertJsonPath('data.notes', 'Entrega combinada')
            ->assertJsonPath('data.store.legalName', 'GUINU ATACADÃO LTDA')
            ->assertJsonPath('data.fiscal.defaultCfop', '5102');
    }

    public function test_issue_then_show_returns_document_with_history(): void
    {
        $token = $this->adminToken();
        $order = Order::factory()->create(['status' => 'delivered']);

        $id = $this->withToken($token)
            ->postJson("/api/v1/admin/orders/{$order->id}/invoice", ['notes' => 'Obrigado pela compra.'])
            ->assertStatus(201)
            ->assertJsonPath('data.number', 1)
            ->assertJsonPath('data.series', '1')
            ->json('data.id');

        $this->withToken($token)->getJson("/api/v1/admin/invoices/{$id}")
            ->assertOk()
            ->assertJsonPath('data.status', 'issued')
            ->assertJsonPath('data.notes', 'Obrigado pela compra.')
            ->assertJsonPath('data.history.0.status', 'issued')
            ->assertJsonStructure(['data' => ['fiscal', 'store', 'history']]);
    }

    public function test_issue_twice_conflicts(): void
    {
        $token = $this->adminToken();
        $order = Order::factory()->create(['status' => 'payment_approved']);

        $this->withToken($token)->postJson("/api/v1/admin/orders/{$order->id}/invoice")->assertStatus(201);
        $this->withToken($token)->postJson("/api/v1/admin/orders/{$order->id}/invoice")->assertStatus(409);
    }

    public function test_update_notes_and_cancel(): void
    {
        $token = $this->adminToken();
        $order = Order::factory()->create(['status' => 'payment_approved']);
        $id = $this->withToken($token)->postJson("/api/v1/admin/orders/{$order->id}/invoice")->json('data.id');

        $this->withToken($token)->patchJson("/api/v1/admin/invoices/{$id}", ['notes' => 'Observação nova'])
            ->assertOk()
            ->assertJsonPath('data.notes', 'Observação nova');

        $this->withToken($token)->postJson("/api/v1/admin/invoices/{$id}/cancel", ['reason' => 'Dados incorretos no documento'])
            ->assertOk()
            ->assertJsonPath('data.status', 'canceled');

        $this->assertDatabaseHas('invoices', ['id' => $id, 'status' => 'canceled']);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/invoices')->assertStatus(401);
    }
}

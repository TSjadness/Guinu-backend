<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_privacy_requests(): void
    {
        Customer::factory()->create([
            'data_deletion_requested_at' => now(),
        ]);
        Customer::factory()->create(); // no request

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/privacy-requests')
            ->assertOk();

        $this->assertCount(1, $response->json('data'));
    }

    public function test_admin_can_anonymize_customer(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'João Silva',
            'email' => 'joao@example.com',
            'data_deletion_requested_at' => now(),
        ]);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/privacy-requests/{$customer->id}/anonymize")
            ->assertNoContent();

        $customer->refresh();
        $this->assertEquals('Usuário Anonimizado', $customer->name);
        $this->assertNotNull($customer->anonymized_at);
    }

    public function test_admin_can_decline_privacy_request(): void
    {
        $customer = Customer::factory()->create([
            'data_deletion_requested_at' => now(),
        ]);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/privacy-requests/{$customer->id}/decline", [
                'reason' => 'Pedido pendente em andamento.',
            ])
            ->assertNoContent();

        $customer->refresh();
        $this->assertNull($customer->data_deletion_requested_at);
    }

    public function test_unauthenticated_cannot_access_privacy_requests(): void
    {
        $this->getJson('/api/v1/admin/privacy-requests')->assertUnauthorized();
    }
}

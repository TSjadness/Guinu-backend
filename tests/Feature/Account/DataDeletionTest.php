<?php

namespace Tests\Feature\Account;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DataDeletionTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsCustomer(string $password = 'Pass@1234'): array
    {
        $customer = Customer::factory()->create(['password' => bcrypt($password)]);
        $token = $customer->createToken('api')->plainTextToken;

        return [$customer, $customer, $token];
    }

    public function test_requests_data_deletion(): void
    {
        [, $customer, $token] = $this->actingAsCustomer();

        $this->withToken($token)->postJson('/api/v1/account/data-deletion', [
            'password' => 'Pass@1234',
            'confirm' => true,
            'reason' => 'Não quero mais usar o serviço.',
        ])->assertStatus(201);

        $this->assertNotNull($customer->fresh()->data_deletion_requested_at);
    }

    public function test_cannot_duplicate_deletion_request(): void
    {
        [, $customer, $token] = $this->actingAsCustomer();
        $customer->update(['data_deletion_requested_at' => now()]);

        $this->withToken($token)->postJson('/api/v1/account/data-deletion', [
            'password' => 'Pass@1234',
            'confirm' => true,
        ])->assertStatus(409);
    }

    public function test_requires_correct_password(): void
    {
        [, , $token] = $this->actingAsCustomer();

        $this->withToken($token)->postJson('/api/v1/account/data-deletion', [
            'password' => 'WrongPass@1',
            'confirm' => true,
        ])->assertStatus(422);
    }

    public function test_cancels_deletion_request(): void
    {
        [, $customer, $token] = $this->actingAsCustomer();
        $customer->update(['data_deletion_requested_at' => now()]);

        $this->withToken($token)->deleteJson('/api/v1/account/data-deletion')
            ->assertNoContent();

        $this->assertNull($customer->fresh()->data_deletion_requested_at);
    }

    public function test_cancel_requires_existing_request(): void
    {
        [, , $token] = $this->actingAsCustomer();

        $this->withToken($token)->deleteJson('/api/v1/account/data-deletion')
            ->assertStatus(404);
    }
}

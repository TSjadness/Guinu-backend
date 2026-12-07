<?php

namespace Tests\Feature\Account;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddressTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsCustomer(): array
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->create(['user_id' => $user->id]);
        $token = $user->createToken('api')->plainTextToken;

        return [$user, $customer, $token];
    }

    private function addressPayload(array $overrides = []): array
    {
        return array_merge([
            'label' => 'Casa',
            'recipient' => 'Marina Costa',
            'zipCode' => '01310100',
            'street' => 'Avenida Paulista',
            'number' => '1000',
            'complement' => 'Apto 42',
            'district' => 'Bela Vista',
            'city' => 'São Paulo',
            'state' => 'SP',
            'isDefault' => false,
        ], $overrides);
    }

    public function test_lists_addresses(): void
    {
        [, $customer, $token] = $this->actingAsCustomer();
        $customer->addresses()->create([
            'label' => 'Casa', 'recipient' => 'Marina', 'zip_code' => '01310100',
            'street' => 'Av Paulista', 'number' => '1', 'district' => 'BV',
            'city' => 'SP', 'state' => 'SP', 'is_default' => false,
        ]);

        $this->withToken($token)
            ->getJson('/api/v1/account/addresses')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_creates_address(): void
    {
        [, , $token] = $this->actingAsCustomer();

        $response = $this->withToken($token)
            ->postJson('/api/v1/account/addresses', $this->addressPayload());

        $response->assertStatus(201)
            ->assertJsonPath('data.city', 'São Paulo')
            ->assertJsonPath('data.zipCode', '01310100');
    }

    public function test_first_address_becomes_default(): void
    {
        [, , $token] = $this->actingAsCustomer();

        $response = $this->withToken($token)
            ->postJson('/api/v1/account/addresses', $this->addressPayload(['isDefault' => false]));

        $response->assertJsonPath('data.isDefault', true);
    }

    public function test_set_default_address(): void
    {
        [, $customer, $token] = $this->actingAsCustomer();

        $addr1 = $customer->addresses()->create(['label' => 'Casa', 'recipient' => 'M', 'zip_code' => '01310100', 'street' => 'Av P', 'number' => '1', 'district' => 'BV', 'city' => 'SP', 'state' => 'SP', 'is_default' => true]);
        $addr2 = $customer->addresses()->create(['label' => 'Trabalho', 'recipient' => 'M', 'zip_code' => '04101300', 'street' => 'R X', 'number' => '2', 'district' => 'VI', 'city' => 'SP', 'state' => 'SP', 'is_default' => false]);

        $this->withToken($token)
            ->putJson("/api/v1/account/addresses/{$addr2->id}/default")
            ->assertOk()
            ->assertJsonPath('data.isDefault', true);

        $this->assertDatabaseHas('addresses', ['id' => $addr1->id, 'is_default' => false]);
    }

    public function test_deletes_own_address(): void
    {
        [, $customer, $token] = $this->actingAsCustomer();
        $addr = $customer->addresses()->create(['label' => 'Casa', 'recipient' => 'M', 'zip_code' => '01310100', 'street' => 'Av', 'number' => '1', 'district' => 'BV', 'city' => 'SP', 'state' => 'SP', 'is_default' => true]);

        $this->withToken($token)
            ->deleteJson("/api/v1/account/addresses/{$addr->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('addresses', ['id' => $addr->id]);
    }

    public function test_cannot_access_other_customer_address(): void
    {
        [, , $token] = $this->actingAsCustomer();

        $other = User::factory()->create();
        $otherCustomer = Customer::factory()->create(['user_id' => $other->id]);
        $otherAddr = $otherCustomer->addresses()->create(['label' => 'Casa', 'recipient' => 'O', 'zip_code' => '01310100', 'street' => 'R', 'number' => '1', 'district' => 'BV', 'city' => 'SP', 'state' => 'SP', 'is_default' => false]);

        $this->withToken($token)
            ->deleteJson("/api/v1/account/addresses/{$otherAddr->id}")
            ->assertStatus(404);
    }

    public function test_requires_valid_state(): void
    {
        [, , $token] = $this->actingAsCustomer();

        $this->withToken($token)
            ->postJson('/api/v1/account/addresses', $this->addressPayload(['state' => 'XX']))
            ->assertStatus(422);
    }
}

<?php

namespace Tests\Feature\Account;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function actingAsCustomer(): array
    {
        $user = User::factory()->create(['name' => 'Marina Costa', 'email' => 'marina@test.com']);
        Customer::factory()->create(['user_id' => $user->id, 'cpf' => null, 'phone' => '11999999999']);
        $token = $user->createToken('api')->plainTextToken;

        return [$user, $token];
    }

    public function test_returns_profile(): void
    {
        [, $token] = $this->actingAsCustomer();

        $this->withToken($token)
            ->getJson('/api/v1/account/profile')
            ->assertOk()
            ->assertJsonPath('data.email', 'marina@test.com');
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/account/profile')->assertStatus(401);
    }

    public function test_updates_profile(): void
    {
        [, $token] = $this->actingAsCustomer();

        $response = $this->withToken($token)->patchJson('/api/v1/account/profile', [
            'name' => 'Marina Souza',
            'phone' => '11988888888',
        ]);

        $response->assertOk()->assertJsonPath('data.name', 'Marina Souza');
        $this->assertDatabaseHas('customers', ['phone' => '11988888888']);
    }

    public function test_requires_full_name_on_update(): void
    {
        [, $token] = $this->actingAsCustomer();

        $this->withToken($token)->patchJson('/api/v1/account/profile', [
            'name' => 'Onlyname',
            'phone' => '11999999999',
        ])->assertStatus(422);
    }

    public function test_can_set_cpf_when_empty(): void
    {
        [, $token] = $this->actingAsCustomer();

        $this->withToken($token)->patchJson('/api/v1/account/profile', [
            'name' => 'Marina Costa',
            'phone' => '11999999999',
            'cpf' => '529.982.247-25',
        ])->assertOk();

        $this->assertDatabaseHas('customers', ['cpf' => '52998224725']);
    }

    public function test_cannot_change_cpf_once_set(): void
    {
        $user = User::factory()->create();
        Customer::factory()->withCpf()->create(['user_id' => $user->id]);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)->patchJson('/api/v1/account/profile', [
            'name' => 'Test User',
            'phone' => '11999999999',
            'cpf' => '529.982.247-25',
        ])->assertStatus(422);
    }
}

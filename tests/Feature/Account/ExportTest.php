<?php

namespace Tests\Feature\Account;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_exports_personal_data(): void
    {
        $user = User::factory()->create(['email' => 'test@test.com']);
        Customer::factory()->create(['user_id' => $user->id, 'name' => 'Test User']);
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/account/export')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['exportedAt', 'profile' => ['name', 'email'], 'addresses', 'orders', 'reviews'],
            ])
            ->assertJsonPath('data.profile.email', 'test@test.com');
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/account/export')->assertStatus(401);
    }
}

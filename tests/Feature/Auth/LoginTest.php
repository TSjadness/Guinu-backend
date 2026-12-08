<?php

namespace Tests\Feature\Auth;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function createCustomer(): Customer
    {
        return Customer::factory()->create([
            'email' => 'cliente@test.com',
            'password' => bcrypt('Senha@1234'),
        ]);
    }

    public function test_customer_can_login(): void
    {
        $this->createCustomer();

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'cliente@test.com',
            'password' => 'Senha@1234',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'data' => ['token', 'tokenType', 'expiresAt', 'user' => ['id', 'type']],
            ]);
    }

    public function test_rejects_wrong_password(): void
    {
        $this->createCustomer();

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'cliente@test.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('message', 'E-mail ou senha incorretos.');
    }

    public function test_rejects_nonexistent_email(): void
    {
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'nope@test.com',
            'password' => 'Senha@1234',
        ]);

        $response->assertStatus(401);
    }

    public function test_rejects_inactive_account(): void
    {
        Customer::factory()->create([
            'email' => 'inactive@test.com',
            'password' => bcrypt('Senha@1234'),
            'status' => 'inactive',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'inactive@test.com',
            'password' => 'Senha@1234',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('message', 'Esta conta está desativada. Fale com o atendimento.');
    }

    public function test_admin_login_blocks_customers(): void
    {
        // A customer account does not exist in the admin (users) table at all,
        // so the admin login simply rejects it as unknown credentials.
        $this->createCustomer();

        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'cliente@test.com',
            'password' => 'Senha@1234',
        ]);

        $response->assertStatus(401)
            ->assertJsonPath('message', 'E-mail ou senha incorretos.');
    }

    public function test_admin_can_login_to_admin_area(): void
    {
        User::factory()->admin()->create([
            'email' => 'admin@test.com',
            'password' => bcrypt('Admin@1234'),
        ]);

        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'admin@test.com',
            'password' => 'Admin@1234',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.user.role', 'admin');
    }

    public function test_logout_revokes_token(): void
    {
        $user = $this->createCustomer();
        $tokenModel = $user->createToken('api');
        $token = $tokenModel->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertNoContent();

        // Token must be gone from the DB
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $tokenModel->accessToken->id]);
    }

    public function test_me_returns_authenticated_user(): void
    {
        $user = $this->createCustomer();
        $token = $user->createToken('api')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'cliente@test.com');
    }
}

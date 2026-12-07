<?php

namespace Tests\Feature\Auth;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    private function createCustomer(): User
    {
        $user = User::factory()->create([
            'email' => 'cliente@test.com',
            'password' => bcrypt('Senha@1234'),
        ]);
        Customer::factory()->create(['user_id' => $user->id]);

        return $user;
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
                'data' => ['token', 'tokenType', 'expiresAt', 'user' => ['id', 'role']],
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
        $user = User::factory()->create([
            'email' => 'inactive@test.com',
            'password' => bcrypt('Senha@1234'),
            'status' => 'inactive',
        ]);
        Customer::factory()->create(['user_id' => $user->id]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'inactive@test.com',
            'password' => 'Senha@1234',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('message', 'Esta conta está desativada. Fale com o atendimento.');
    }

    public function test_admin_login_blocks_customers(): void
    {
        $this->createCustomer();

        $response = $this->postJson('/api/v1/admin/auth/login', [
            'email' => 'cliente@test.com',
            'password' => 'Senha@1234',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('message', 'Esta conta não tem acesso ao painel administrativo.');
    }

    public function test_admin_can_login_to_admin_area(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin@test.com',
            'password' => bcrypt('Admin@1234'),
        ]);
        Customer::factory()->create(['user_id' => $admin->id]);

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

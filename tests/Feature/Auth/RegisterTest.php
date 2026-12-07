<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ana Souza',
            'email' => 'ana@exemplo.com',
            'cpf' => '529.982.247-25',
            'phone' => '(11) 98888-7777',
            'password' => 'Senha@1234',
            'password_confirmation' => 'Senha@1234',
            'marketingOptIn' => false,
            'acceptTerms' => true,
        ], $overrides);
    }

    public function test_registers_user_and_returns_token(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/auth/register', $this->payload());

        $response->assertStatus(201)
            ->assertJsonStructure([
                'data' => ['token', 'tokenType', 'expiresAt', 'user' => ['id', 'name', 'email', 'role', 'customerId']],
            ])
            ->assertJsonPath('data.user.email', 'ana@exemplo.com')
            ->assertJsonPath('data.user.role', 'customer')
            ->assertJsonPath('data.tokenType', 'Bearer');

        $this->assertDatabaseHas('users', ['email' => 'ana@exemplo.com']);
        $this->assertDatabaseHas('customers', ['cpf' => '52998224725']);
    }

    public function test_requires_full_name(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->payload(['name' => 'Ana']));

        $response->assertStatus(422)
            ->assertJsonPath('details.fieldErrors.name', 'Informe nome e sobrenome.');
    }

    public function test_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'ana@exemplo.com']);

        $response = $this->postJson('/api/v1/auth/register', $this->payload());

        $response->assertStatus(422)
            ->assertJsonPath('details.fieldErrors.email', 'Este e-mail já está cadastrado.');
    }

    public function test_rejects_invalid_cpf(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->payload(['cpf' => '111.111.111-11']));

        $response->assertStatus(422);
    }

    public function test_requires_accepted_terms(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->payload(['acceptTerms' => false]));

        $response->assertStatus(422);
    }

    public function test_requires_strong_password(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->payload([
            'password' => 'onlyletters',
            'password_confirmation' => 'onlyletters',
        ]));

        $response->assertStatus(422);
    }

    public function test_passwords_must_match(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->payload([
            'password_confirmation' => 'Different@1',
        ]));

        $response->assertStatus(422);
    }

    public function test_normalizes_email_to_lowercase(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/register', $this->payload(['email' => 'ANA@EXEMPLO.COM']));

        $this->assertDatabaseHas('users', ['email' => 'ana@exemplo.com']);
    }
}

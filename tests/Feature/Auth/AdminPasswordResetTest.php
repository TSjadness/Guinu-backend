<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AdminPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_creates_token_for_admin(): void
    {
        User::factory()->admin()->create(['email' => 'admin@test.com']);

        $this->postJson('/api/v1/admin/auth/forgot-password', ['email' => 'admin@test.com'])
            ->assertStatus(202);

        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'admin@test.com']);
    }

    public function test_forgot_password_always_returns_202_for_unknown_email(): void
    {
        $this->postJson('/api/v1/admin/auth/forgot-password', ['email' => 'nobody@test.com'])
            ->assertStatus(202);

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'nobody@test.com']);
    }

    public function test_reset_password_with_valid_token(): void
    {
        $admin = User::factory()->admin()->create([
            'email' => 'admin@test.com',
            'password' => bcrypt('OldPass@1'),
        ]);
        $token = Password::broker('users')->createToken($admin);

        $this->postJson('/api/v1/admin/auth/reset-password', [
            'token' => $token,
            'email' => 'admin@test.com',
            'password' => 'NewPass@1234',
            'password_confirmation' => 'NewPass@1234',
        ])->assertOk();

        $this->assertTrue(Hash::check('NewPass@1234', $admin->fresh()->password));
    }

    public function test_reset_password_rejects_invalid_token(): void
    {
        User::factory()->admin()->create(['email' => 'admin@test.com']);

        $this->postJson('/api/v1/admin/auth/reset-password', [
            'token' => 'invalidtoken123',
            'email' => 'admin@test.com',
            'password' => 'NewPass@1234',
            'password_confirmation' => 'NewPass@1234',
        ])->assertStatus(422);
    }
}

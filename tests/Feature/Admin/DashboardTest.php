<?php

namespace Tests\Feature\Admin;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_admin_can_login(): void
    {
        User::factory()->admin()->create(['email' => 'boss@guinu.test', 'password' => 'Secret@123']);

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'boss@guinu.test', 'password' => 'Secret@123'])
            ->assertOk()
            ->assertJsonPath('data.user.role', 'admin')
            ->assertJsonStructure(['data' => ['token', 'tokenType', 'user' => ['id', 'name', 'email', 'role', 'permissions']]]);
    }

    public function test_customer_identity_cannot_login_to_admin(): void
    {
        // Identidade de cliente (model Customer) não é um User admin/staff → 401.
        Customer::factory()->create(['email' => 'cli@guinu.test']);

        $this->postJson('/api/v1/admin/auth/login', ['email' => 'cli@guinu.test', 'password' => 'Secret@123'])
            ->assertStatus(401);
    }

    public function test_nav_counts_returns_badge_shape(): void
    {
        $this->withToken($this->adminToken())
            ->getJson('/api/v1/admin/nav-counts')
            ->assertOk()
            ->assertJsonStructure(['data' => [
                'awaitingPayment',
                'toPrepare',
                'inPreparation',
                'readyToShip',
                'openReturns',
                'pendingReviews',
                'unreadNotifications',
                'lowStock',
                'privacy',
            ]]);
    }

    public function test_dashboard_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/dashboard')->assertStatus(401);
    }
}

<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('api')->plainTextToken;
    }

    public function test_index_lists_team_members(): void
    {
        $admin = $this->admin();
        User::factory()->staff()->create(['permissions' => ['orders' => ['view']]]);

        $this->withToken($this->tokenFor($admin))->getJson('/api/v1/admin/team')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_store_creates_staff_with_permissions(): void
    {
        $this->withToken($this->tokenFor($this->admin()))->postJson('/api/v1/admin/team', [
            'name' => 'Funcionário',
            'email' => 'func@loja.com',
            'role' => 'staff',
            'permissions' => ['orders' => ['view', 'edit']],
        ])
            ->assertCreated()
            ->assertJsonPath('data.role', 'staff')
            ->assertJsonPath('data.email', 'func@loja.com');

        $this->assertDatabaseHas('users', ['email' => 'func@loja.com', 'role' => Role::Staff->value]);
    }

    public function test_store_staff_without_modules_fails(): void
    {
        $this->withToken($this->tokenFor($this->admin()))->postJson('/api/v1/admin/team', [
            'name' => 'Sem módulos',
            'email' => 'semmod@loja.com',
            'role' => 'staff',
            'permissions' => [],
        ])->assertStatus(422);
    }

    public function test_store_duplicate_email_conflicts(): void
    {
        $existing = User::factory()->staff()->create(['permissions' => ['orders' => ['view']]]);

        $this->withToken($this->tokenFor($this->admin()))->postJson('/api/v1/admin/team', [
            'name' => 'Repetido',
            'email' => $existing->email,
            'role' => 'staff',
            'permissions' => ['orders' => ['view']],
        ])->assertStatus(409);
    }

    public function test_update_changes_role_and_email(): void
    {
        $staff = User::factory()->staff()->create(['permissions' => ['orders' => ['view']]]);

        $this->withToken($this->tokenFor($this->admin()))->putJson("/api/v1/admin/team/{$staff->id}", [
            'name' => 'Promovido',
            'email' => 'promo@loja.com',
            'role' => 'admin',
        ])
            ->assertOk()
            ->assertJsonPath('data.role', 'admin')
            ->assertJsonPath('data.email', 'promo@loja.com');
    }

    public function test_cannot_change_own_access(): void
    {
        $admin = $this->admin();

        $this->withToken($this->tokenFor($admin))->putJson("/api/v1/admin/team/{$admin->id}", [
            'role' => 'staff',
            'permissions' => ['orders' => ['view']],
        ])->assertStatus(422);
    }

    public function test_can_demote_another_admin_when_others_remain(): void
    {
        $admin = $this->admin();
        $target = User::factory()->admin()->create();

        $this->withToken($this->tokenFor($admin))->putJson("/api/v1/admin/team/{$target->id}", [
            'role' => 'staff',
            'permissions' => ['orders' => ['view']],
        ])->assertOk()->assertJsonPath('data.role', 'staff');
    }

    public function test_cannot_deactivate_self(): void
    {
        $admin = $this->admin();

        $this->withToken($this->tokenFor($admin))->patchJson("/api/v1/admin/team/{$admin->id}/status", [
            'status' => 'inactive',
        ])->assertStatus(422);
    }

    public function test_can_deactivate_another_member(): void
    {
        $admin = $this->admin();
        $target = User::factory()->staff()->create(['permissions' => ['orders' => ['view']]]);

        $this->withToken($this->tokenFor($admin))->patchJson("/api/v1/admin/team/{$target->id}/status", [
            'status' => 'inactive',
        ])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_send_reset_link(): void
    {
        $staff = User::factory()->staff()->create(['permissions' => ['orders' => ['view']]]);

        $this->withToken($this->tokenFor($this->admin()))->postJson("/api/v1/admin/team/{$staff->id}/reset-link")
            ->assertNoContent();
    }
}

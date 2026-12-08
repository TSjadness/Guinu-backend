<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminMeTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_update_profile(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/me/profile', [
                'name' => 'Nome Atualizado',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nome Atualizado');

        $this->assertDatabaseHas('users', ['id' => $admin->id, 'name' => 'Nome Atualizado']);
    }

    public function test_admin_can_update_preferences(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/me/preferences', [
                'adminPrefs' => ['theme' => 'dark'],
            ])
            ->assertNoContent();

        $admin->refresh();
        $this->assertEquals('dark', $admin->admin_prefs['theme']);
    }

    public function test_admin_can_change_password(): void
    {
        $admin = User::factory()->admin()->create([
            'password' => Hash::make('senhaAntiga123'),
        ]);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/me/password', [
                'currentPassword' => 'senhaAntiga123',
                'newPassword' => 'novaSenha456',
            ])
            ->assertNoContent();

        $admin->refresh();
        $this->assertTrue(Hash::check('novaSenha456', $admin->password));
    }

    public function test_wrong_current_password_rejected(): void
    {
        $admin = User::factory()->admin()->create([
            'password' => Hash::make('correta123'),
        ]);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/v1/admin/me/password', [
                'currentPassword' => 'errada123',
                'newPassword' => 'novaSenha456',
            ])
            ->assertUnprocessable();
    }

    public function test_unauthenticated_cannot_update_profile(): void
    {
        $this->putJson('/api/v1/admin/me/profile', ['name' => 'Teste'])->assertUnauthorized();
    }
}

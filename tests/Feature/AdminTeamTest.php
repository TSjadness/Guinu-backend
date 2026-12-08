<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminTeamTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_team(): void
    {
        User::factory()->staff()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/team')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_admin_can_show_team_member(): void
    {
        $member = User::factory()->staff()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson("/api/v1/admin/team/{$member->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $member->id);
    }

    public function test_admin_can_create_team_member(): void
    {
        Mail::fake();

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/team', [
                'name' => 'Novo Funcionário',
                'email' => 'func@guinu.demo',
                'permissions' => ['orders' => ['view', 'edit']],
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Novo Funcionário');

        $this->assertDatabaseHas('users', ['email' => 'func@guinu.demo']);
    }

    public function test_cannot_create_member_with_duplicate_email(): void
    {
        Mail::fake();

        User::factory()->create(['email' => 'dup@guinu.demo']);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/team', [
                'name' => 'Outro',
                'email' => 'dup@guinu.demo',
            ])
            ->assertStatus(409);
    }

    public function test_admin_can_update_team_member(): void
    {
        $member = User::factory()->staff()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/team/{$member->id}", [
                'name' => 'Nome Atualizado',
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Nome Atualizado');
    }

    public function test_admin_can_set_member_status(): void
    {
        $member = User::factory()->staff()->create(['status' => 'active']);

        $this->actingAs($this->admin(), 'sanctum')
            ->patchJson("/api/v1/admin/team/{$member->id}/status", ['status' => 'inactive'])
            ->assertOk();

        $this->assertDatabaseHas('users', ['id' => $member->id, 'status' => 'inactive']);
    }

    public function test_admin_can_send_reset_link(): void
    {
        Mail::fake();

        $member = User::factory()->staff()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/team/{$member->id}/reset-link")
            ->assertNoContent();
    }

    public function test_unauthenticated_cannot_access_team(): void
    {
        $this->getJson('/api/v1/admin/team')->assertUnauthorized();
    }
}

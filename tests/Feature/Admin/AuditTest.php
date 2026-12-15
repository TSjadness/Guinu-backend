<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AuditTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    private function log(string $entity, string $actorId, string $actorName): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'entity' => $entity,
            'entity_id' => (string) Str::uuid(),
            'action' => "{$entity}.update",
            'actor_id' => $actorId,
            'actor_name' => $actorName,
            'created_at' => now(),
        ]);
    }

    public function test_lists_logs_with_filters(): void
    {
        $this->log('product', 'a1', 'Ana');
        $this->log('order', 'b2', 'Bruno');

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/audit')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.at', fn ($v) => $v !== null)
            ->assertJsonCount(2, 'filters.entities')
            ->assertJsonCount(2, 'filters.actors');
    }

    public function test_filters_by_entity(): void
    {
        $this->log('product', 'a1', 'Ana');
        $this->log('order', 'b2', 'Bruno');

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/audit?entity=order')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.entity', 'order');
    }

    public function test_requires_audit_permission(): void
    {
        $token = User::factory()->staff()->create(['permissions' => []])->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/admin/audit')->assertForbidden();
    }
}

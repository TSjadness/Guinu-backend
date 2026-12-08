<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminAuditTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_audit_log(): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'entity' => 'product',
            'entity_id' => (string) Str::uuid(),
            'action' => 'created',
            'created_at' => now(),
        ]);

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/audit')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta']);
    }

    public function test_admin_can_filter_audit_by_entity(): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'entity' => 'product',
            'entity_id' => (string) Str::uuid(),
            'action' => 'updated',
            'created_at' => now(),
        ]);

        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'entity' => 'order',
            'entity_id' => (string) Str::uuid(),
            'action' => 'status_changed',
            'created_at' => now(),
        ]);

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/audit?entity=product')
            ->assertOk();

        $this->assertCount(1, $response->json('data'));
        $this->assertEquals('product', $response->json('data.0.entity'));
    }

    public function test_unauthenticated_cannot_access_audit(): void
    {
        $this->getJson('/api/v1/admin/audit')->assertUnauthorized();
    }
}

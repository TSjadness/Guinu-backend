<?php

namespace Tests\Feature\Admin;

use App\Enums\PageStatus;
use App\Models\InstitutionalPage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PoliciesTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    private function policy(string $slug = 'termos-de-uso'): InstitutionalPage
    {
        return InstitutionalPage::create([
            'slug' => $slug,
            'title' => 'Termos',
            'body' => 'Conteúdo inicial com mais de vinte caracteres.',
            'status' => PageStatus::Draft->value,
            'updated_at' => now(),
        ]);
    }

    public function test_index_lists_policies(): void
    {
        $this->policy();

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/policies')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'termos-de-uso');
    }

    public function test_save_draft_then_publish(): void
    {
        $this->policy();
        $token = $this->adminToken();

        $this->withToken($token)->putJson('/api/v1/admin/policies/termos-de-uso/draft', [
            'title' => 'Termos atualizados',
            'body' => 'Novo conteúdo com mais de vinte caracteres garantidos.',
        ])
            ->assertOk()
            ->assertJsonPath('data.draft.title', 'Termos atualizados');

        $this->withToken($token)->postJson('/api/v1/admin/policies/termos-de-uso/publish')
            ->assertOk()
            ->assertJsonPath('data.status', 'published')
            ->assertJsonPath('data.title', 'Termos atualizados')
            ->assertJsonPath('data.draft', null);
    }

    public function test_publish_without_draft_fails(): void
    {
        $this->policy();

        $this->withToken($this->adminToken())->postJson('/api/v1/admin/policies/termos-de-uso/publish')
            ->assertStatus(422);
    }

    public function test_unpublish(): void
    {
        $this->policy()->update(['status' => PageStatus::Published->value, 'published_at' => now()]);

        $this->withToken($this->adminToken())->postJson('/api/v1/admin/policies/termos-de-uso/unpublish')
            ->assertOk()
            ->assertJsonPath('data.status', 'unpublished');
    }

    public function test_delete_resets_policy(): void
    {
        $this->policy()->update(['status' => PageStatus::Published->value]);

        $this->withToken($this->adminToken())->deleteJson('/api/v1/admin/policies/termos-de-uso')
            ->assertNoContent();

        $this->assertSame('', InstitutionalPage::find('termos-de-uso')->body);
    }

    public function test_requires_seo_permission(): void
    {
        $token = User::factory()->staff()->create(['permissions' => []])->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/admin/policies')->assertForbidden();
    }
}

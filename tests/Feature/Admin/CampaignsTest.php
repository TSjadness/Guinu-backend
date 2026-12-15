<?php

namespace Tests\Feature\Admin;

use App\Models\Campaign;
use App\Models\CampaignStat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CampaignsTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_index_lists_campaigns_with_stats_and_full_fields(): void
    {
        $campaign = Campaign::factory()->create(['name' => 'Black Friday', 'priority' => 90]);
        CampaignStat::create(['campaign_id' => $campaign->id, 'device' => 'mobile', 'views' => 100, 'clicks' => 10, 'closes' => 5]);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/campaigns')
            ->assertOk()
            ->assertJsonPath('data.0.id', $campaign->id)
            ->assertJsonPath('data.0.rules.trigger', 'immediate')
            ->assertJsonPath('data.0.stats.0.device', 'mobile')
            ->assertJsonPath('data.0.stats.0.views', 100);
    }

    public function test_store_creates_campaign(): void
    {
        $response = $this->withToken($this->adminToken())->postJson('/api/v1/admin/campaigns', [
            'name' => 'Nova Campanha',
            'mode' => 'builder',
            'format' => 'topbar',
            'status' => 'draft',
            'priority' => 50,
            'audiences' => ['all'],
            'content' => ['title' => 'Promo'],
        ]);

        $response->assertCreated()->assertJsonPath('data.name', 'Nova Campanha');
        $this->assertDatabaseHas('campaigns', ['name' => 'Nova Campanha']);
    }

    public function test_update_changes_campaign(): void
    {
        $campaign = Campaign::factory()->create();

        $this->withToken($this->adminToken())
            ->putJson("/api/v1/admin/campaigns/{$campaign->id}", ['priority' => 10])
            ->assertOk()
            ->assertJsonPath('data.priority', 10);
    }

    public function test_set_status(): void
    {
        $campaign = Campaign::factory()->create(['status' => 'active']);

        $this->withToken($this->adminToken())
            ->patchJson("/api/v1/admin/campaigns/{$campaign->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_duplicate_creates_draft_copy(): void
    {
        $campaign = Campaign::factory()->create(['name' => 'Origem', 'status' => 'active']);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/campaigns/{$campaign->id}/duplicate")
            ->assertCreated()
            ->assertJsonPath('data.status', 'draft');

        $this->assertSame(2, Campaign::count());
    }

    public function test_destroy_removes_campaign(): void
    {
        $campaign = Campaign::factory()->create();
        CampaignStat::create(['campaign_id' => $campaign->id, 'device' => 'mobile', 'views' => 1, 'clicks' => 0, 'closes' => 0]);

        $this->withToken($this->adminToken())
            ->deleteJson("/api/v1/admin/campaigns/{$campaign->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('campaigns', ['id' => $campaign->id]);
    }

    public function test_link_targets_returns_slugs(): void
    {
        $this->withToken($this->adminToken())->getJson('/api/v1/admin/campaigns/link-targets')
            ->assertOk()
            ->assertJsonStructure(['data' => ['products', 'collections', 'pages', 'fixed']]);
    }

    public function test_index_requires_admin(): void
    {
        $this->getJson('/api/v1/admin/campaigns')->assertUnauthorized();
    }
}

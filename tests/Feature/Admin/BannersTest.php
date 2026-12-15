<?php

namespace Tests\Feature\Admin;

use App\Models\Banner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BannersTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_index_lists_banners_with_state(): void
    {
        $banner = Banner::factory()->create(['title' => 'Promo', 'status' => 'active']);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/banners')
            ->assertOk()
            ->assertJsonPath('data.0.id', $banner->id)
            ->assertJsonPath('data.0.title', 'Promo')
            ->assertJsonPath('data.0.state', 'active');
    }

    public function test_store_creates_banner(): void
    {
        $response = $this->withToken($this->adminToken())->postJson('/api/v1/admin/banners', [
            'placement' => 'hero',
            'title' => 'Novo banner',
            'imageDesktop' => 'https://x/d.jpg',
            'imageMobile' => 'https://x/m.jpg',
            'imageAlt' => 'Banner da home',
            'link' => '/colecoes/verao',
            'status' => 'active',
        ]);

        $response->assertCreated()->assertJsonPath('data.title', 'Novo banner');
        $this->assertDatabaseHas('banners', ['title' => 'Novo banner']);
    }

    public function test_update_changes_banner(): void
    {
        $banner = Banner::factory()->create(['title' => 'Antigo']);

        $this->withToken($this->adminToken())
            ->putJson("/api/v1/admin/banners/{$banner->id}", ['title' => 'Atualizado'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Atualizado');
    }

    public function test_set_status(): void
    {
        $banner = Banner::factory()->create(['status' => 'active']);

        $this->withToken($this->adminToken())
            ->patchJson("/api/v1/admin/banners/{$banner->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');
    }

    public function test_move_swaps_sort_order(): void
    {
        $first = Banner::factory()->create(['placement' => 'hero', 'sort_order' => 1]);
        $second = Banner::factory()->create(['placement' => 'hero', 'sort_order' => 2]);

        $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/banners/{$second->id}/move", ['direction' => 'up'])
            ->assertOk();

        $this->assertSame(1, $second->fresh()->sort_order);
        $this->assertSame(2, $first->fresh()->sort_order);
    }

    public function test_destroy(): void
    {
        $banner = Banner::factory()->create();

        $this->withToken($this->adminToken())
            ->deleteJson("/api/v1/admin/banners/{$banner->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('banners', ['id' => $banner->id]);
    }

    public function test_index_requires_admin(): void
    {
        $this->getJson('/api/v1/admin/banners')->assertUnauthorized();
    }
}

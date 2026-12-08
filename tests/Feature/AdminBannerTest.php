<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminBannerTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function bannerPayload(array $overrides = []): array
    {
        return array_merge([
            'placement' => 'hero',
            'title' => 'Banner Teste',
            'imageDesktop' => 'https://example.com/desktop.jpg',
            'imageMobile' => 'https://example.com/mobile.jpg',
            'imageAlt' => 'Descrição da imagem',
            'link' => '/produtos',
            'status' => 'active',
        ], $overrides);
    }

    public function test_admin_can_list_banners(): void
    {
        Banner::factory()->count(3)->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/banners')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_admin_can_show_banner(): void
    {
        $banner = Banner::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson("/api/v1/admin/banners/{$banner->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $banner->id);
    }

    public function test_admin_can_create_banner(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/banners', $this->bannerPayload())
            ->assertCreated()
            ->assertJsonPath('data.title', 'Banner Teste');
    }

    public function test_admin_can_update_banner(): void
    {
        $banner = Banner::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->putJson("/api/v1/admin/banners/{$banner->id}", ['title' => 'Atualizado'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Atualizado');
    }

    public function test_admin_can_set_banner_status(): void
    {
        $banner = Banner::factory()->create(['status' => 'active']);

        $this->actingAs($this->admin(), 'sanctum')
            ->patchJson("/api/v1/admin/banners/{$banner->id}/status", ['status' => 'inactive'])
            ->assertOk();

        $this->assertDatabaseHas('banners', ['id' => $banner->id, 'status' => 'inactive']);
    }

    public function test_admin_can_delete_banner(): void
    {
        $banner = Banner::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->deleteJson("/api/v1/admin/banners/{$banner->id}")
            ->assertNoContent();

        $this->assertDatabaseMissing('banners', ['id' => $banner->id]);
    }

    public function test_admin_can_move_banner(): void
    {
        $b1 = Banner::factory()->create(['sort_order' => 1]);
        $b2 = Banner::factory()->create(['sort_order' => 2]);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/banners/{$b1->id}/move", ['direction' => 'down'])
            ->assertOk();
    }

    public function test_unauthenticated_cannot_access_admin_banners(): void
    {
        $this->getJson('/api/v1/admin/banners')->assertUnauthorized();
    }
}

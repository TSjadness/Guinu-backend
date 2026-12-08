<?php

namespace Tests\Feature;

use App\Models\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Settings::create(['id' => 'main', 'announcements' => [], 'benefits' => [], 'home_sections' => [], 'brand_blocks' => []]);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_get_content(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/content')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_admin_can_update_announcements(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/admin/content/announcements', [
                'announcements' => [
                    ['text' => 'Frete grátis acima de R$299', 'link' => null],
                ],
            ])
            ->assertNoContent();
    }

    public function test_admin_can_update_benefits(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/admin/content/benefits', [
                'benefits' => [
                    ['title' => 'Envio rápido', 'text' => 'Entrega em até 5 dias úteis', 'icon' => 'truck'],
                ],
            ])
            ->assertNoContent();
    }

    public function test_admin_can_update_home_sections(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/admin/content/home-sections', [
                'sections' => [
                    ['key' => 'featured', 'title' => 'Destaques', 'enabled' => true],
                ],
            ])
            ->assertNoContent();
    }

    public function test_admin_can_update_brand_blocks(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/admin/content/brand-blocks', [
                'aboutTitle' => 'Sobre a GUINU',
                'aboutText' => 'Somos uma marca de moda masculina.',
            ])
            ->assertNoContent();
    }

    public function test_unauthenticated_cannot_access_admin_content(): void
    {
        $this->getJson('/api/v1/admin/content')->assertUnauthorized();
    }
}

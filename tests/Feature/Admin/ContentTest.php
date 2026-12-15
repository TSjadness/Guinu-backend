<?php

namespace Tests\Feature\Admin;

use App\Models\InstitutionalPage;
use App\Models\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    private function seedSettings(): void
    {
        Settings::create([
            'id' => 'main',
            'announcements' => [],
            'benefits' => [],
            'home_sections' => [['key' => 'featured', 'title' => 'Destaques', 'enabled' => true]],
            'brand_blocks' => ['aboutTitle' => 'Sobre', 'aboutText' => 'Texto', 'newsletterTitle' => 'News', 'newsletterText' => 'Assine'],
        ]);
    }

    public function test_index_returns_content_overview(): void
    {
        $this->seedSettings();
        InstitutionalPage::create(['slug' => 'sobre', 'title' => 'Sobre nós', 'body' => str_repeat('a', 30), 'status' => 'published']);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/content')
            ->assertOk()
            ->assertJsonPath('data.pages.0.slug', 'sobre')
            ->assertJsonPath('data.brandBlocks.aboutTitle', 'Sobre')
            ->assertJsonPath('data.homeSections.0.key', 'featured');
    }

    public function test_update_page(): void
    {
        $this->seedSettings();
        InstitutionalPage::create(['slug' => 'sobre', 'title' => 'Antigo', 'body' => str_repeat('a', 30), 'status' => 'published']);

        $this->withToken($this->adminToken())
            ->putJson('/api/v1/admin/content/pages/sobre', ['title' => 'Novo título', 'body' => str_repeat('b', 30)])
            ->assertOk()
            ->assertJsonPath('data.title', 'Novo título');

        $this->assertSame('Novo título', InstitutionalPage::find('sobre')->title);
    }

    public function test_update_announcements(): void
    {
        $this->seedSettings();

        $this->withToken($this->adminToken())
            ->putJson('/api/v1/admin/content/announcements', ['announcements' => [['id' => 'a1', 'text' => 'Frete grátis']]])
            ->assertNoContent();

        $this->assertSame('Frete grátis', Settings::find('main')->announcements[0]['text']);
    }

    public function test_update_benefits(): void
    {
        $this->seedSettings();

        $this->withToken($this->adminToken())
            ->putJson('/api/v1/admin/content/benefits', ['benefits' => [['id' => 'b1', 'title' => 'Entrega', 'text' => 'Rápida', 'icon' => 'truck']]])
            ->assertNoContent();

        $this->assertSame('truck', Settings::find('main')->benefits[0]['icon']);
    }

    public function test_update_home_sections(): void
    {
        $this->seedSettings();

        $this->withToken($this->adminToken())
            ->putJson('/api/v1/admin/content/home-sections', ['sections' => [['key' => 'featured', 'title' => 'Destaques', 'enabled' => false]]])
            ->assertNoContent();

        $this->assertFalse(Settings::find('main')->home_sections[0]['enabled']);
    }

    public function test_update_brand_blocks(): void
    {
        $this->seedSettings();

        $this->withToken($this->adminToken())
            ->putJson('/api/v1/admin/content/brand-blocks', ['aboutTitle' => 'Nossa história', 'aboutText' => 'Texto', 'newsletterTitle' => 'News', 'newsletterText' => 'Assine'])
            ->assertNoContent();

        $this->assertSame('Nossa história', Settings::find('main')->brand_blocks['aboutTitle']);
    }

    public function test_index_requires_admin(): void
    {
        $this->getJson('/api/v1/admin/content')->assertUnauthorized();
    }
}

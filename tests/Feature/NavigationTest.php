<?php

namespace Tests\Feature;

use App\Enums\PageStatus;
use App\Models\Category;
use App\Models\InstitutionalPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_navigation_returns_public_settings(): void
    {
        $this->getJson('/api/v1/navigation')
            ->assertOk()
            ->assertJsonStructure(['data' => [
                'categories', 'freeShippingMinCents', 'pixDiscountPercent',
                'returnsWindowDays', 'wholesaleEnabled', 'guestCheckoutEnabled',
            ]])
            ->assertJsonPath('data.pixDiscountPercent', 5)
            ->assertJsonPath('data.returnsWindowDays', 30);
    }

    public function test_navigation_includes_categories_with_children(): void
    {
        $parent = Category::factory()->create(['status' => 'active', 'parent_id' => null]);
        $child = Category::factory()->create(['status' => 'active', 'parent_id' => $parent->id]);

        $response = $this->getJson('/api/v1/navigation')->assertOk();

        $categories = $response->json('data.categories');
        $found = collect($categories)->firstWhere('id', $parent->id);
        $this->assertNotNull($found);
        $this->assertCount(1, $found['children']);
    }

    public function test_page_returns_published_content(): void
    {
        InstitutionalPage::create([
            'slug' => 'sobre',
            'title' => 'Sobre a loja',
            'body' => 'Somos uma loja incrível.',
            'status' => PageStatus::Published->value,
        ]);

        $this->getJson('/api/v1/pages/sobre')
            ->assertOk()
            ->assertJsonPath('data.title', 'Sobre a loja');
    }

    public function test_page_returns_404_for_draft(): void
    {
        InstitutionalPage::create([
            'slug' => 'rascunho',
            'title' => 'Rascunho',
            'body' => 'Conteúdo draft.',
            'status' => PageStatus::Draft->value,
        ]);

        $this->getJson('/api/v1/pages/rascunho')->assertStatus(404);
    }

    public function test_page_returns_404_for_unknown_slug(): void
    {
        $this->getJson('/api/v1/pages/nao-existe')->assertStatus(404);
    }
}

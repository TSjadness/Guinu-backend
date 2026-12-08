<?php

namespace Tests\Feature;

use App\Models\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminStoreSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Settings::create(['id' => 'main', 'announcements' => [], 'benefits' => [], 'home_sections' => [], 'brand_blocks' => []]);
    }

    public function test_admin_can_get_store_settings(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/settings/store')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_admin_can_update_store_settings(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/admin/settings/store', [
                'checkout' => ['guestCheckout' => true],
            ])
            ->assertNoContent();

        $settings = Settings::find('main');
        $this->assertTrue($settings->checkout['guestCheckout']);
    }

    public function test_unauthenticated_cannot_access_store_settings(): void
    {
        $this->getJson('/api/v1/admin/settings/store')->assertUnauthorized();
    }
}

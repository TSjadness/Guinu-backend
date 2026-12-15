<?php

namespace Tests\Feature\Admin;

use App\Models\Settings;
use App\Models\User;
use App\Services\Catalog\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShippingSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        SettingsService::flush();
    }

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_show_returns_masked_config_with_webhook_urls(): void
    {
        $response = $this->withToken($this->adminToken())
            ->getJson('/api/v1/admin/settings/shipping')
            ->assertOk()
            ->assertJsonStructure(['data' => [
                'carrier', 'origin', 'handlingDays', 'methods', 'freeShipping',
                'carriers' => [
                    'superfrete' => ['environment', 'tokenSet', 'webhookSecretSet', 'webhookUrl'],
                    'melhorenvio' => ['environment', 'tokenSet', 'webhookSecretSet', 'webhookUrl'],
                ],
            ]]);

        $this->assertFalse($response->json('data.carriers.melhorenvio.tokenSet'));
        $this->assertStringContainsString('/webhooks/shipping/melhorenvio', $response->json('data.carriers.melhorenvio.webhookUrl'));
    }

    public function test_update_persists_carrier_and_encrypts_credentials(): void
    {
        $this->withToken($this->adminToken())
            ->putJson('/api/v1/admin/settings/shipping', [
                'carrier' => 'melhorenvio',
                'carriers' => [
                    'melhorenvio' => ['environment' => 'production', 'token' => 'tok-123', 'webhookSecret' => 'wh-abc'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.carrier', 'melhorenvio')
            ->assertJsonPath('data.carriers.melhorenvio.tokenSet', true)
            ->assertJsonPath('data.carriers.melhorenvio.environment', 'production');

        // O token nunca volta em texto e é guardado criptografado.
        $stored = Settings::find('main')->shipping['carriers']['melhorenvio'];
        $this->assertNotSame('tok-123', $stored['token']);
        $this->assertSame('tok-123', Crypt::decryptString($stored['token']));
        $this->assertSame('wh-abc', Crypt::decryptString($stored['webhookSecret']));
    }

    public function test_update_preserves_secret_when_omitted(): void
    {
        $token = $this->adminToken();

        $this->withToken($token)->putJson('/api/v1/admin/settings/shipping', [
            'carriers' => ['melhorenvio' => ['token' => 'tok-123']],
        ])->assertOk();

        // Segunda chamada sem token: preserva o valor anterior.
        $this->withToken($token)->putJson('/api/v1/admin/settings/shipping', [
            'carriers' => ['melhorenvio' => ['environment' => 'production']],
        ])->assertOk()->assertJsonPath('data.carriers.melhorenvio.tokenSet', true);

        $stored = Settings::find('main')->shipping['carriers']['melhorenvio'];
        $this->assertSame('tok-123', Crypt::decryptString($stored['token']));
    }

    public function test_test_connection_returns_balance(): void
    {
        Http::fake([
            'sandbox.melhorenvio.com.br/api/v2/me/balance' => Http::response(['balance' => 150.75], 200),
        ]);

        $this->withToken($this->adminToken())
            ->postJson('/api/v1/admin/settings/shipping/test', [
                'carrier' => 'melhorenvio',
                'token' => 'tok-xyz',
            ])
            ->assertOk()
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.balance', 150.75);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/settings/shipping')->assertUnauthorized();
    }
}

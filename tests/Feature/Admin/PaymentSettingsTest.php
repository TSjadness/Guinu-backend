<?php

namespace Tests\Feature\Admin;

use App\Models\Settings;
use App\Models\User;
use App\Services\Catalog\SettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentSettingsTest extends TestCase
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

    public function test_show_returns_masked_config_with_webhook_url(): void
    {
        $response = $this->withToken($this->adminToken())
            ->getJson('/api/v1/admin/settings/payment')
            ->assertOk()
            ->assertJsonStructure(['data' => [
                'enabledMethods', 'maxInstallments',
                'gateway' => ['provider', 'environment', 'publicKey', 'accessTokenSet', 'webhookSecretSet', 'webhookUrl'],
            ]]);

        $this->assertFalse($response->json('data.gateway.accessTokenSet'));
        $this->assertStringContainsString('/webhooks/mercadopago', $response->json('data.gateway.webhookUrl'));
    }

    public function test_update_persists_methods_and_encrypts_credentials(): void
    {
        $this->withToken($this->adminToken())
            ->putJson('/api/v1/admin/settings/payment', [
                'enabledMethods' => ['pix', 'credit_card'],
                'maxInstallments' => 12,
                'gateway' => [
                    'environment' => 'production',
                    'publicKey' => 'APP_USR-pub-123',
                    'accessToken' => 'APP_USR-secret-456',
                    'webhookSecret' => 'wh-secret-789',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.gateway.accessTokenSet', true)
            ->assertJsonPath('data.gateway.webhookSecretSet', true)
            ->assertJsonPath('data.gateway.publicKey', 'APP_USR-pub-123')
            ->assertJsonPath('data.gateway.environment', 'production');

        // Secrets nunca voltam em texto e são guardados criptografados.
        $stored = Settings::find('main')->payments['gateway'];
        $this->assertNotSame('APP_USR-secret-456', $stored['accessToken']);
        $this->assertSame('APP_USR-secret-456', Crypt::decryptString($stored['accessToken']));
        $this->assertSame('wh-secret-789', Crypt::decryptString($stored['webhookSecret']));
        // Public key fica em claro (usada pelo frontend).
        $this->assertSame('APP_USR-pub-123', $stored['publicKey']);
    }

    public function test_update_preserves_secret_when_omitted(): void
    {
        $token = $this->adminToken();

        $this->withToken($token)->putJson('/api/v1/admin/settings/payment', [
            'gateway' => ['accessToken' => 'tok-123'],
        ])->assertOk();

        $this->withToken($token)->putJson('/api/v1/admin/settings/payment', [
            'gateway' => ['environment' => 'production'],
        ])->assertOk()->assertJsonPath('data.gateway.accessTokenSet', true);

        $stored = Settings::find('main')->payments['gateway'];
        $this->assertSame('tok-123', Crypt::decryptString($stored['accessToken']));
    }

    public function test_test_connection_ok(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/payment_methods' => Http::response([['id' => 'pix'], ['id' => 'visa']], 200),
        ]);

        $this->withToken($this->adminToken())
            ->postJson('/api/v1/admin/settings/payment/test', ['accessToken' => 'APP_USR-xyz'])
            ->assertOk()
            ->assertJsonPath('data.ok', true);
    }

    public function test_test_connection_reports_failure(): void
    {
        Http::fake([
            'api.mercadopago.com/v1/payment_methods' => Http::response(['message' => 'invalid token'], 401),
        ]);

        $this->withToken($this->adminToken())
            ->postJson('/api/v1/admin/settings/payment/test', ['accessToken' => 'bad'])
            ->assertOk()
            ->assertJsonPath('data.ok', false);
    }

    public function test_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/settings/payment')->assertUnauthorized();
    }
}

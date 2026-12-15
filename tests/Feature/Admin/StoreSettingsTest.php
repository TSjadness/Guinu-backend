<?php

namespace Tests\Feature\Admin;

use App\Models\Settings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_show_returns_defaults_when_unset(): void
    {
        $this->withToken($this->adminToken())->getJson('/api/v1/admin/settings/store')
            ->assertOk()
            ->assertJsonPath('data.name', 'GUINU ATACADÃO')
            ->assertJsonPath('data.address.state', 'PE')
            ->assertJsonPath('data.socials.instagram', 'https://www.instagram.com/guinuatacadao');
    }

    public function test_update_persists_store_profile(): void
    {
        $payload = [
            'name' => 'Loja Nova',
            'description' => 'Descrição nova',
            'legalName' => 'Loja Nova LTDA',
            'cnpj' => '42.044.752/0001-02',
            'stateRegistration' => '123',
            'address' => [
                'zipCode' => '01153000',
                'street' => 'Rua A',
                'number' => '10',
                'complement' => 'Sala 2',
                'district' => 'Centro',
                'city' => 'São Paulo',
                'state' => 'SP',
            ],
            'email' => 'contato@loja.com',
            'phone' => '81999998888',
            'whatsapp' => '5581999998888',
            'serviceHours' => '8h às 18h',
            'socials' => ['instagram' => 'https://instagram.com/loja'],
            'pickupPoints' => [
                ['id' => 'p1', 'name' => 'Ponto 1', 'address' => 'Rua X', 'schedule' => 'Seg a Sex'],
            ],
            'logoDark' => '',
            'logoLight' => '',
        ];

        $this->withToken($this->adminToken())->putJson('/api/v1/admin/settings/store', $payload)
            ->assertOk()
            ->assertJsonPath('data.name', 'Loja Nova')
            ->assertJsonPath('data.address.city', 'São Paulo')
            ->assertJsonPath('data.pickupPoints.0.name', 'Ponto 1');

        $this->assertSame('Loja Nova', Settings::find('main')->store['name']);

        $this->withToken($this->adminToken())->getJson('/api/v1/admin/settings/store')
            ->assertOk()
            ->assertJsonPath('data.name', 'Loja Nova')
            ->assertJsonPath('data.email', 'contato@loja.com');
    }

    public function test_requires_settings_permission(): void
    {
        $token = User::factory()->staff()->create(['permissions' => []])->createToken('api')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/admin/settings/store')->assertForbidden();
        $this->withToken($token)->putJson('/api/v1/admin/settings/store', ['name' => 'X'])->assertForbidden();
    }
}

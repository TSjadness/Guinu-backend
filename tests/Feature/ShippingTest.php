<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShippingTest extends TestCase
{
    use RefreshDatabase;

    public function test_quotes_shipping_for_valid_cep(): void
    {
        $this->postJson('/api/v1/shipping/quote', [
            'zip' => '01310100',
            'lines' => [],
            'subtotalCents' => 0,
        ])
            ->assertOk()
            ->assertJsonStructure(['data' => ['destination', 'options', 'missingForFreeCents']])
            ->assertJsonPath('data.destination.state', 'SP');
    }

    public function test_returns_pac_and_sedex_options(): void
    {
        $response = $this->postJson('/api/v1/shipping/quote', [
            'zip' => '01310100',
            'subtotalCents' => 0,
        ])->assertOk();

        $methods = collect($response->json('data.options'))->pluck('method')->all();
        $this->assertContains('pac', $methods);
        $this->assertContains('sedex', $methods);
    }

    public function test_free_shipping_above_threshold(): void
    {
        $response = $this->postJson('/api/v1/shipping/quote', [
            'zip' => '01310100',
            'subtotalCents' => 50000, // R$500 > R$399 threshold
        ])->assertOk();

        $pacOption = collect($response->json('data.options'))->firstWhere('method', 'pac');
        $this->assertTrue($pacOption['free']);
        $this->assertEquals(0, $pacOption['priceCents']);
    }

    public function test_missing_for_free_cents_below_threshold(): void
    {
        $response = $this->postJson('/api/v1/shipping/quote', [
            'zip' => '01310100',
            'subtotalCents' => 10000, // R$100
        ])->assertOk();

        // missingForFree = 39900 - 10000 = 29900
        $this->assertEquals(29900, $response->json('data.missingForFreeCents'));
    }

    public function test_returns_404_for_invalid_cep(): void
    {
        $this->postJson('/api/v1/shipping/quote', [
            'zip' => '00000000',
            'subtotalCents' => 0,
        ])->assertStatus(404);
    }

    public function test_zip_code_lookup_returns_state(): void
    {
        $this->getJson('/api/v1/zip-codes/01310100')
            ->assertOk()
            ->assertJsonPath('data.state', 'SP')
            ->assertJsonPath('data.zipCode', '01310100');
    }

    public function test_zip_code_lookup_404_for_invalid(): void
    {
        $this->getJson('/api/v1/zip-codes/00000000')
            ->assertStatus(404);
    }
}

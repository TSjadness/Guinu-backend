<?php

namespace Tests\Feature;

use App\Models\NewsletterSubscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NewsletterTest extends TestCase
{
    use RefreshDatabase;

    public function test_subscribes_new_email(): void
    {
        $this->postJson('/api/v1/newsletter', [
            'email' => 'novocliente@test.com',
            'consent' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.alreadySubscribed', false);

        $this->assertDatabaseHas('newsletter_subscribers', ['email' => 'novocliente@test.com']);
    }

    public function test_returns_already_subscribed_true_for_duplicate(): void
    {
        NewsletterSubscriber::factory()->create(['email' => 'ja@test.com']);

        $this->postJson('/api/v1/newsletter', [
            'email' => 'ja@test.com',
            'consent' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.alreadySubscribed', true);

        $this->assertDatabaseCount('newsletter_subscribers', 1);
    }

    public function test_requires_consent(): void
    {
        $this->postJson('/api/v1/newsletter', [
            'email' => 'test@test.com',
            'consent' => false,
        ])->assertStatus(422);
    }

    public function test_requires_valid_email(): void
    {
        $this->postJson('/api/v1/newsletter', [
            'email' => 'not-an-email',
            'consent' => true,
        ])->assertStatus(422);
    }

    public function test_contact_validates_subject(): void
    {
        $this->postJson('/api/v1/contact', [
            'name' => 'João Silva',
            'email' => 'joao@test.com',
            'subject' => 'Sujeito inválido',
            'message' => 'Mensagem de teste com mais de dez caracteres.',
        ])->assertStatus(422);
    }

    public function test_contact_accepts_valid_payload(): void
    {
        $this->postJson('/api/v1/contact', [
            'name' => 'João Silva',
            'email' => 'joao@test.com',
            'subject' => 'Outros',
            'message' => 'Preciso de ajuda com meu pedido urgente.',
        ])->assertStatus(202);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Email;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminEmailTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_emails(): void
    {
        Email::create([
            'id' => (string) Str::uuid(),
            'to' => 'test@example.com',
            'subject' => 'Bem-vindo',
            'template' => 'welcome',
        ]);

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/emails')
            ->assertOk()
            ->assertJsonStructure(['data', 'meta']);
    }

    public function test_admin_can_show_email(): void
    {
        $email = Email::create([
            'id' => (string) Str::uuid(),
            'to' => 'test@example.com',
            'subject' => 'Bem-vindo',
            'template' => 'welcome',
            'read' => false,
        ]);

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson("/api/v1/admin/emails/{$email->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $email->id);

        // Email should be marked as read
        $this->assertDatabaseHas('emails', ['id' => $email->id, 'read' => true]);
    }

    public function test_admin_can_get_email_templates(): void
    {
        $response = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/email-templates')
            ->assertOk();

        $this->assertArrayHasKey('config', $response->json('data'));
        $this->assertArrayHasKey('kinds', $response->json('data'));
        $this->assertCount(20, $response->json('data.kinds'));
    }

    public function test_admin_can_save_template_config(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/admin/email-templates/config', [
                'fromName' => 'GUINU Store',
                'accentColor' => '#FF5733',
            ])
            ->assertNoContent();
    }

    public function test_admin_can_save_kind_texts(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/admin/email-templates/kinds/welcome', [
                'subject' => 'Bem-vindo à GUINU',
                'title' => 'Sua conta foi criada',
            ])
            ->assertNoContent();
    }

    public function test_invalid_kind_rejected(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/v1/admin/email-templates/kinds/nonexistent_kind', [
                'subject' => 'Teste',
            ])
            ->assertUnprocessable();
    }

    public function test_admin_can_send_test_email(): void
    {
        Mail::fake();

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/email-templates/test', [
                'to' => 'admin@example.com',
                'kind' => 'welcome',
            ])
            ->assertNoContent();
    }

    public function test_unauthenticated_cannot_access_emails(): void
    {
        $this->getJson('/api/v1/admin/emails')->assertUnauthorized();
    }
}

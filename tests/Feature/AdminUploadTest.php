<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminUploadTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_upload_image(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('product.jpg', 100, 100);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/uploads', ['file' => $file])
            ->assertCreated()
            ->assertJsonStructure(['data' => ['id', 'url']]);
    }

    public function test_uploaded_image_is_converted_to_webp(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('product.jpg', 100, 100);

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/uploads', ['file' => $file])
            ->assertCreated();

        $data = $response->json('data');

        $this->assertSame('image/webp', $data['mimeType']);
        $this->assertStringEndsWith('.webp', $data['path']);

        $storedPath = str_replace('/storage/', '', $data['path']);
        Storage::disk('public')->assertExists($storedPath);
    }

    public function test_upload_rejects_non_image(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->create('document.pdf', 100, 'application/pdf');

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/uploads', ['file' => $file])
            ->assertUnprocessable();
    }

    public function test_upload_rejects_oversized_file(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('huge.jpg')->size(6000); // 6 MB

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/uploads', ['file' => $file])
            ->assertUnprocessable();
    }

    public function test_upload_rejects_oversized_dimensions(): void
    {
        Storage::fake('public');

        // Largura 5001 > teto 5000 (maxWidth). Dispara a regra `dimensions` sem
        // alocar uma imagem gigante no processo de teste.
        $file = UploadedFile::fake()->image('bomb.png', 5001, 10);

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson('/api/v1/admin/uploads', ['file' => $file])
            ->assertUnprocessable();
    }

    public function test_unauthenticated_cannot_upload(): void
    {
        $file = UploadedFile::fake()->image('product.jpg');

        $this->postJson('/api/v1/admin/uploads', ['file' => $file])
            ->assertUnauthorized();
    }
}

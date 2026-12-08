<?php

namespace Tests\Feature;

use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminReviewTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_list_reviews(): void
    {
        Review::factory()->count(3)->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/v1/admin/reviews')
            ->assertOk()
            ->assertJsonStructure(['data']);
    }

    public function test_admin_can_approve_review(): void
    {
        $review = Review::factory()->pending()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->patchJson("/api/v1/admin/reviews/{$review->id}/status", ['status' => 'approved'])
            ->assertOk();

        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'status' => 'approved']);
    }

    public function test_admin_can_reject_review(): void
    {
        $review = Review::factory()->pending()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->patchJson("/api/v1/admin/reviews/{$review->id}/status", ['status' => 'rejected'])
            ->assertOk();

        $this->assertDatabaseHas('reviews', ['id' => $review->id, 'status' => 'rejected']);
    }

    public function test_admin_can_reply_to_review(): void
    {
        $review = Review::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/v1/admin/reviews/{$review->id}/reply", [
                'body' => 'Obrigado pelo seu feedback! Ficamos felizes com sua avaliação.',
            ])
            ->assertOk();

        $this->assertDatabaseHas('reviews', [
            'id' => $review->id,
        ]);
        $review->refresh();
        $this->assertNotNull($review->reply_body);
    }

    public function test_invalid_status_rejected(): void
    {
        $review = Review::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->patchJson("/api/v1/admin/reviews/{$review->id}/status", ['status' => 'invalid'])
            ->assertUnprocessable();
    }

    public function test_unauthenticated_cannot_access_admin_reviews(): void
    {
        $this->getJson('/api/v1/admin/reviews')->assertUnauthorized();
    }
}

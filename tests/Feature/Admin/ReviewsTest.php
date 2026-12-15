<?php

namespace Tests\Feature\Admin;

use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewsTest extends TestCase
{
    use RefreshDatabase;

    private function adminToken(): string
    {
        return User::factory()->admin()->create()->createToken('api')->plainTextToken;
    }

    public function test_index_lists_reviews_with_sentiment_and_relations(): void
    {
        $review = Review::factory()->create(['rating' => 5, 'status' => 'pending']);

        $response = $this->withToken($this->adminToken())->getJson('/api/v1/admin/reviews');

        $response->assertOk()
            ->assertJsonPath('data.0.id', $review->id)
            ->assertJsonPath('data.0.sentiment', 'positive')
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.productName', $review->product->name)
            ->assertJsonPath('data.0.customerName', $review->customer->name)
            ->assertJsonPath('data.0.orderNumber', $review->order->number);
    }

    public function test_index_filters_by_status(): void
    {
        Review::factory()->create(['status' => 'approved']);
        $pending = Review::factory()->pending()->create();

        $response = $this->withToken($this->adminToken())->getJson('/api/v1/admin/reviews?status=pending');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id);
    }

    public function test_set_status_moderates_review(): void
    {
        $review = Review::factory()->pending()->create();

        $response = $this->withToken($this->adminToken())
            ->patchJson("/api/v1/admin/reviews/{$review->id}/status", ['status' => 'approved']);

        $response->assertOk()->assertJsonPath('data.status', 'approved');
        $this->assertSame('approved', $review->fresh()->status->value);
    }

    public function test_reply_publishes_store_answer(): void
    {
        $review = Review::factory()->create();

        $response = $this->withToken($this->adminToken())
            ->postJson("/api/v1/admin/reviews/{$review->id}/reply", ['body' => 'Obrigado pelo feedback!']);

        $response->assertOk()->assertJsonPath('data.replyBody', 'Obrigado pelo feedback!');
        $this->assertSame('Obrigado pelo feedback!', $review->fresh()->reply_body);
    }

    public function test_index_requires_admin(): void
    {
        $this->getJson('/api/v1/admin/reviews')->assertUnauthorized();
    }
}

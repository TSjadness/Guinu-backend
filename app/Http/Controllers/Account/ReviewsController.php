<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\CreateReviewRequest;
use App\Models\Customer;
use App\Services\Review\ReviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewsController extends Controller
{
    /** Listar avaliações feitas pelo cliente. */
    public function index(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user();

        $reviewableItems = ReviewService::listReviewableItems($customer);
        $reviews = ReviewService::listCustomerReviews($customer)->load('product.images');

        return response()->json([
            'data' => [
                'reviewableItems' => $reviewableItems,
                'reviews' => $reviews->map(fn ($r) => [
                    'id' => $r->id,
                    'productId' => $r->product_id,
                    'orderId' => $r->order_id,
                    'rating' => $r->rating,
                    'title' => $r->title,
                    'body' => $r->body,
                    'status' => $r->status->value,
                    'publicName' => $r->author_name,
                    'reply' => $r->reply,
                    'replyAt' => $r->reply_at?->toISOString(),
                    'createdAt' => $r->created_at->toISOString(),
                    'productName' => $r->product?->name,
                    'productSlug' => $r->product?->slug,
                    'image' => $r->product?->images->sortBy('sort_order')->first()?->src,
                ])->all(),
            ],
        ]);
    }

    /** Publicar avaliação de produto. */
    public function store(CreateReviewRequest $request): JsonResponse
    {
        $review = ReviewService::createReview($request->validated(), $request->user());

        return response()->json([
            'data' => [
                'id' => $review->id,
                'productId' => $review->product_id,
                'orderId' => $review->order_id,
                'rating' => $review->rating,
                'title' => $review->title,
                'status' => $review->status->value,
                'createdAt' => $review->created_at->toISOString(),
            ],
        ], 201);
    }
}

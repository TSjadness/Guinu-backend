<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Review\AdminReviewService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewAdminController extends Controller
{
    /** Listar avaliações com filtros. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Reviews, PermissionAction::View);

        $paginator = AdminReviewService::listReviews($request->query());

        return response()->json([
            'data' => $paginator->map(fn ($r) => [
                'id' => $r->id,
                'productId' => $r->product_id,
                'productName' => $r->product?->name,
                'productSlug' => $r->product?->slug,
                'productImage' => $r->product?->images->sortBy('sort_order')->first()?->src,
                'customerId' => $r->customer_id,
                'customerName' => $r->customer?->name,
                'customerEmail' => $r->customer?->email,
                'orderId' => $r->order_id,
                'orderNumber' => $r->order?->number,
                'rating' => $r->rating,
                'title' => $r->title,
                'body' => $r->body,
                'status' => $r->status?->value,
                'sentiment' => self::sentiment($r->rating),
                'isDemo' => $r->is_demo,
                'replyBody' => $r->reply_body,
                'replyAt' => $r->reply_at?->toISOString(),
                'replyBy' => $r->reply_by,
                'createdAt' => $r->created_at?->toISOString(),
            ])->values()->all(),
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /** Moderar avaliação (aprovar/rejeitar). */
    public function setStatus(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Reviews, PermissionAction::Edit);

        $request->validate(['status' => ['required', 'in:approved,rejected,pending']]);

        $review = AdminReviewService::moderateReview($id, $request->input('status'), $request->user());

        return response()->json(['data' => ['id' => $review->id, 'status' => $review->status?->value]]);
    }

    /** Responder a uma avaliação. */
    public function reply(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Reviews, PermissionAction::Edit);

        $request->validate([
            'body' => ['required', 'string', 'max:600'],
        ]);

        $review = AdminReviewService::replyToReview($id, $request->input('body'), $request->user());

        return response()->json(['data' => [
            'id' => $review->id,
            'replyBody' => $review->reply_body,
            'replyAt' => $review->reply_at?->toISOString(),
            'replyBy' => $review->reply_by,
        ]]);
    }

    private static function sentiment(int $rating): string
    {
        if ($rating >= 4) {
            return 'positive';
        }

        if ($rating === 3) {
            return 'neutral';
        }

        return 'negative';
    }
}

<?php

namespace App\Services\Review;

use App\Enums\ReviewStatus;
use App\Exceptions\DomainException;
use App\Models\Review;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AdminReviewService
{
    public static function listReviews(array $params): LengthAwarePaginator
    {
        $q = Review::with(['product:id,name,slug', 'product.images', 'customer:id,name,email', 'order:id,number'])
            ->orderBy('created_at', 'desc');

        if (! empty($params['q'])) {
            $term = '%'.mb_strtolower(trim($params['q'])).'%';
            $q->where(function ($query) use ($term): void {
                $query->whereRaw('LOWER(title) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(body) LIKE ?', [$term])
                    ->orWhereHas('product', fn ($p) => $p->whereRaw('LOWER(name) LIKE ?', [$term]))
                    ->orWhereHas('customer', fn ($c) => $c->whereRaw('LOWER(name) LIKE ?', [$term]));
            });
        }

        if (! empty($params['status'])) {
            $q->where('status', $params['status']);
        }

        if (! empty($params['rating'])) {
            $q->where('rating', (int) $params['rating']);
        }

        $perPage = min(50, max(1, (int) ($params['perPage'] ?? 20)));

        return $q->paginate($perPage);
    }

    public static function moderateReview(string $id, string $status, User $actor): Review
    {
        $review = Review::findOrFail($id);

        $allowed = [ReviewStatus::Approved->value, ReviewStatus::Rejected->value, ReviewStatus::Pending->value];
        if (! in_array($status, $allowed, true)) {
            throw DomainException::validation('Status inválido.');
        }

        $before = ['status' => $review->status->value];
        $review->status = ReviewStatus::from($status);
        $review->save();

        AuditService::record('review', $review->id, 'status_changed', $before, ['status' => $status], $actor->id);

        return $review->load(['product:id,name,slug', 'customer:id,name,email']);
    }

    public static function replyToReview(string $id, string $body, User $actor): Review
    {
        $review = Review::findOrFail($id);

        $review->reply_body = $body;
        $review->reply_at = now();
        $review->reply_by = $actor->name;
        $review->save();

        AuditService::record('review', $review->id, 'replied', null, ['reply_body' => $body], $actor->id);

        return $review->load(['product:id,name,slug', 'customer:id,name,email']);
    }
}

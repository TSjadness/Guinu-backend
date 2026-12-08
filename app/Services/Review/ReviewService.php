<?php

namespace App\Services\Review;

use App\Enums\NotificationKind;
use App\Enums\OrderStatus;
use App\Enums\ReviewStatus;
use App\Exceptions\DomainException;
use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

class ReviewService
{
    /** @return array<int, array{orderId:string,orderNumber:string,deliveredAt:string|null,productId:string,productName:string,image:string|null,colorName:string|null,size:string|null}> */
    public static function listReviewableItems(Customer $customer): array
    {
        $deliveredOrders = $customer->orders()
            ->where('status', OrderStatus::Delivered->value)
            ->with('items')
            ->orderByDesc('delivered_at')
            ->get();

        $reviewedProductIds = Review::where('customer_id', $customer->id)
            ->pluck('product_id')
            ->all();

        return collect($deliveredOrders)
            ->flatMap(fn ($order) => $order->items->map(fn ($item) => [
                'order' => $order,
                'item' => $item,
            ]))
            ->filter(fn ($x) => ! in_array($x['item']->product_id, $reviewedProductIds, strict: true))
            ->groupBy(fn ($x) => $x['item']->product_id)
            ->map(fn ($rows) => $rows->sortByDesc(fn ($x) => $x['order']->delivered_at)->first())
            ->values()
            ->map(fn ($x) => [
                'orderId' => $x['order']->id,
                'orderNumber' => $x['order']->number,
                'deliveredAt' => $x['order']->delivered_at?->toISOString(),
                'productId' => $x['item']->product_id,
                'productName' => $x['item']->product_name,
                'image' => $x['item']->image,
                'colorName' => $x['item']->color_name,
                'size' => $x['item']->size,
            ])
            ->all();
    }

    public static function listCustomerReviews(Customer $customer): Collection
    {
        return Review::where('customer_id', $customer->id)
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * @param  array{
     *   orderId: string,
     *   productId: string,
     *   rating: int,
     *   title: string,
     *   body: string,
     * }  $data
     */
    public static function createReview(array $data, User $user): Review
    {
        /** @var Customer $customer */
        $customer = $user->customer;

        $order = $customer->orders()
            ->with('items')
            ->find($data['orderId']);

        if (! $order) {
            throw DomainException::notFound('Pedido não encontrado.');
        }

        if ($order->status !== OrderStatus::Delivered) {
            throw DomainException::businessRule('Avaliações só estão disponíveis após a entrega do pedido.');
        }

        $productInOrder = $order->items->contains(fn ($item) => $item->product_id === $data['productId']);
        if (! $productInOrder) {
            throw DomainException::notFound('Produto não encontrado no pedido.');
        }

        $alreadyReviewed = Review::where('customer_id', $customer->id)
            ->where('product_id', $data['productId'])
            ->exists();

        if ($alreadyReviewed) {
            throw DomainException::conflict('Você já avaliou este produto.');
        }

        /** @var Review $review */
        $review = Review::create([
            'customer_id' => $customer->id,
            'product_id' => $data['productId'],
            'order_id' => $order->id,
            'rating' => $data['rating'],
            'title' => $data['title'],
            'body' => $data['body'],
            'status' => ReviewStatus::Pending->value,
            'public_name' => static::abbreviateName($user->name),
            'is_demo' => false,
        ]);

        AdminNotification::firstOrCreate(
            ['dedupe_key' => "review_pending:{$review->id}"],
            [
                'kind' => NotificationKind::ReviewPending->value,
                'title' => 'Nova avaliação para moderar',
                'message' => "{$user->name} avaliou com nota {$data['rating']}: {$data['title']}",
                'link' => "/admin/avaliacoes/{$review->id}",
            ]
        );

        return $review;
    }

    private static function abbreviateName(string $fullName): string
    {
        $parts = explode(' ', trim($fullName));
        if (count($parts) === 1) {
            return $parts[0];
        }
        $first = $parts[0];
        $last = end($parts);

        return "{$first} ".mb_strtoupper(mb_substr($last, 0, 1)).'.';
    }
}

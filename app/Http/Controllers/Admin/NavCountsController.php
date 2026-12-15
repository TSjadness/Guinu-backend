<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\InventoryItem;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\Review;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NavCountsController extends Controller
{
    /** Retornar contagens para badges de navegação do painel. */
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'awaitingPayment' => Order::where('status', OrderStatus::AwaitingPayment->value)->count(),
            'toPrepare' => Order::where('status', OrderStatus::PaymentApproved->value)->count(),
            'inPreparation' => Order::where('status', OrderStatus::InPreparation->value)->count(),
            'readyToShip' => Order::where('status', OrderStatus::ReadyToShip->value)->count(),
            'openReturns' => ReturnRequest::whereIn('status', [
                ReturnStatus::Requested->value,
                ReturnStatus::Approved->value,
                ReturnStatus::Received->value,
            ])->count(),
            'pendingReviews' => Review::where('status', ReviewStatus::Pending->value)->count(),
            'unreadNotifications' => AdminNotification::where('read', false)->count(),
            'lowStock' => InventoryItem::whereRaw('on_hand - reserved <= min_stock')
                ->whereHas('variant', fn ($q) => $q->where('active', true))
                ->count(),
            'privacy' => Customer::whereNotNull('data_deletion_requested_at')
                ->whereNull('anonymized_at')
                ->count(),
        ]]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\AdminNotification;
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
            'readyToShip' => Order::where('status', OrderStatus::ReadyToShip->value)->count(),
            'openReturns' => ReturnRequest::whereIn('status', [
                ReturnStatus::Requested->value,
                ReturnStatus::Approved->value,
                ReturnStatus::Received->value,
            ])->count(),
            'pendingReviews' => Review::where('status', ReviewStatus::Pending->value)->count(),
            'unreadNotifications' => AdminNotification::where('read', false)->count(),
        ]]);
    }
}

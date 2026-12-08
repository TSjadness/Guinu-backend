<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Customer\AdminCustomerService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class RecurringCustomerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::View);

        $paginator = AdminCustomerService::listRecurringCustomers($request->query());
        $minOrders = AdminCustomerService::getRecurringMinOrders();

        return response()->json([
            'data' => $paginator->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'email' => $c->email,
                'statsOrdersCount' => $c->stats_orders_count,
                'statsTotalSpentCents' => $c->stats_total_spent_cents,
                'statsLastOrderAt' => $c->stats_last_order_at?->toISOString(),
            ])->values()->all(),
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
                'minOrders' => $minOrders,
            ],
        ]);
    }

    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::View);

        $customer = AdminCustomerService::getRecurringCustomer($id);

        return response()->json(['data' => [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'statsOrdersCount' => $customer->stats_orders_count,
            'statsTotalSpentCents' => $customer->stats_total_spent_cents,
            'statsLastOrderAt' => $customer->stats_last_order_at?->toISOString(),
            'recentOrders' => $customer->orders->map(fn ($o) => [
                'id' => $o->id,
                'number' => $o->number,
                'status' => $o->status?->value,
                'totalCents' => $o->total_cents,
                'createdAt' => $o->created_at?->toISOString(),
            ])->values()->all(),
        ]]);
    }

    public function updateSettings(Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $request->validate(['minOrders' => ['required', 'integer', 'min:1', 'max:100']]);

        AdminCustomerService::setRecurringMinOrders($request->integer('minOrders'));

        return response()->noContent();
    }
}

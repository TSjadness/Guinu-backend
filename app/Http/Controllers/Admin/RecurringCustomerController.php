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
            'phone' => $customer->phone,
            'cpf' => $customer->cpf,
            'type' => $customer->type?->value,
            'status' => $customer->status?->value,
            'marketingOptIn' => $customer->marketing_opt_in,
            'hasAccount' => $customer->password !== null,
            'statsOrdersCount' => $customer->stats_orders_count,
            'statsTotalSpentCents' => $customer->stats_total_spent_cents,
            'statsLastOrderAt' => $customer->stats_last_order_at?->toISOString(),
            'createdAt' => $customer->created_at?->toISOString(),
            'addresses' => $customer->addresses->map(fn ($a) => [
                'id' => $a->id,
                'label' => $a->label,
                'recipient' => $a->recipient,
                'street' => $a->street,
                'number' => $a->number,
                'complement' => $a->complement,
                'district' => $a->district,
                'city' => $a->city,
                'state' => $a->state,
                'zipCode' => $a->zip_code,
                'isDefault' => (bool) $a->is_default,
            ])->values()->all(),
            'recentOrders' => $customer->orders->map(fn ($o) => [
                'id' => $o->id,
                'number' => $o->number,
                'status' => $o->status?->value,
                'totalCents' => $o->total_cents,
                'createdAt' => $o->created_at?->toISOString(),
                'items' => $o->items->map(fn ($i) => [
                    'id' => $i->id,
                    'productName' => $i->product_name,
                    'colorName' => $i->color_name,
                    'size' => $i->size,
                    'qty' => $i->qty,
                    'unitPriceCents' => $i->unit_price_cents,
                    'totalCents' => $i->total_cents,
                ])->values()->all(),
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

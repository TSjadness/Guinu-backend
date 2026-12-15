<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Customer\AdminCustomerService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::View);

        $paginator = AdminCustomerService::listCustomers($request->query());

        return response()->json([
            'data' => $paginator->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'email' => $c->email,
                'phone' => $c->phone,
                'type' => $c->type?->value,
                'status' => $c->status?->value,
                'statsOrdersCount' => $c->stats_orders_count,
                'statsTotalSpentCents' => $c->stats_total_spent_cents,
                'statsLastOrderAt' => $c->stats_last_order_at?->toISOString(),
                'marketingOptIn' => $c->marketing_opt_in,
                'dataDeletionRequestedAt' => $c->data_deletion_requested_at?->toISOString(),
                'createdAt' => $c->created_at?->toISOString(),
            ])->values()->all(),
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::View);

        $customer = AdminCustomerService::getCustomer($id);

        return response()->json(['data' => [
            'id' => $customer->id,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'cpf' => $customer->cpf,
            'birthDate' => $customer->birth_date,
            'type' => $customer->type?->value,
            'status' => $customer->status?->value,
            'notes' => $customer->notes,
            'marketingOptIn' => $customer->marketing_opt_in,
            'hasAccount' => $customer->password !== null,
            'statsOrdersCount' => $customer->stats_orders_count,
            'statsTotalSpentCents' => $customer->stats_total_spent_cents,
            'statsLastOrderAt' => $customer->stats_last_order_at?->toISOString(),
            'dataDeletionRequestedAt' => $customer->data_deletion_requested_at?->toISOString(),
            'dataDeletionReason' => $customer->data_deletion_reason,
            'anonymizedAt' => $customer->anonymized_at?->toISOString(),
            'termsAcceptedAt' => $customer->terms_accepted_at?->toISOString(),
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
                'itemsCount' => (int) ($o->items_count ?? 0),
                'createdAt' => $o->created_at?->toISOString(),
            ])->values()->all(),
            'returns' => $customer->returnRequests->map(fn ($r) => [
                'id' => $r->id,
                'orderNumber' => $r->order_number,
                'type' => $r->type,
                'status' => $r->status,
                'reason' => $r->reason,
                'createdAt' => $r->created_at?->toISOString(),
            ])->values()->all(),
            'reviews' => $customer->reviews->map(fn ($r) => [
                'id' => $r->id,
                'rating' => $r->rating,
                'title' => $r->title,
                'body' => $r->body,
                'status' => $r->status?->value,
                'createdAt' => $r->created_at?->toISOString(),
            ])->values()->all(),
        ]]);
    }

    public function saveNotes(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $request->validate(['notes' => ['nullable', 'string', 'max:5000']]);

        $customer = AdminCustomerService::saveNotes($id, $request->input('notes', ''));

        return response()->json(['data' => ['id' => $customer->id, 'notes' => $customer->notes]]);
    }

    public function setStatus(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $request->validate(['status' => ['required', 'string', 'in:active,inactive']]);

        $customer = AdminCustomerService::setStatus($id, $request->input('status'));

        return response()->json(['data' => ['id' => $customer->id, 'status' => $customer->status?->value]]);
    }
}

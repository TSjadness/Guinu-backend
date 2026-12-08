<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Models\GiftRule;
use App\Services\Customer\GiftRuleService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class GiftRuleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::View);

        $rules = GiftRuleService::listRules();

        return response()->json(['data' => $rules->map(fn ($r) => static::formatRule($r))->values()->all()]);
    }

    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::View);

        $rule = GiftRuleService::getRule($id);

        return response()->json(['data' => static::formatRule($rule)]);
    }

    public function store(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Create);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'gift' => ['required', 'string', 'max:80'],
            'minOrders' => ['nullable', 'integer', 'min:1'],
            'minPurchaseCents' => ['nullable', 'integer', 'min:0'],
            'messageSubject' => ['required', 'string', 'max:90'],
            'messageBody' => ['required', 'string', 'max:2000'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $rule = GiftRuleService::createRule($data);

        return response()->json(['data' => static::formatRule($rule)], 201);
    }

    public function update(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:60'],
            'gift' => ['nullable', 'string', 'max:80'],
            'minOrders' => ['nullable', 'integer', 'min:1'],
            'minPurchaseCents' => ['nullable', 'integer', 'min:0'],
            'messageSubject' => ['nullable', 'string', 'max:90'],
            'messageBody' => ['nullable', 'string', 'max:2000'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $rule = GiftRuleService::updateRule($id, $data);

        return response()->json(['data' => static::formatRule($rule)]);
    }

    public function setStatus(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $request->validate(['status' => ['required', 'in:active,inactive']]);

        $rule = GiftRuleService::setStatus($id, $request->input('status'));

        return response()->json(['data' => ['id' => $rule->id, 'status' => $rule->status?->value]]);
    }

    public function destroy(string $id, Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Delete);

        GiftRuleService::deleteRule($id);

        return response()->noContent();
    }

    public function dispatch(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Customers, PermissionAction::Edit);

        $sent = GiftRuleService::dispatch($id);

        return response()->json(['data' => ['sent' => $sent]]);
    }

    private static function formatRule(GiftRule $rule): array
    {
        return [
            'id' => $rule->id,
            'name' => $rule->name,
            'gift' => $rule->gift,
            'minOrders' => $rule->min_orders,
            'minPurchaseCents' => $rule->min_purchase_cents,
            'messageSubject' => $rule->message_subject,
            'messageBody' => $rule->message_body,
            'status' => $rule->status?->value,
            'eligibleCount' => $rule->getAttribute('eligible_count'),
            'pendingCount' => $rule->getAttribute('pending_count'),
            'effectiveMinOrders' => $rule->getAttribute('effective_min_orders'),
            'recurringMinOrders' => $rule->getAttribute('recurring_min_orders'),
            'lastDispatchAt' => $rule->last_dispatch_at?->toISOString(),
            'lastDispatchCount' => $rule->last_dispatch_count,
            'createdAt' => $rule->created_at?->toISOString(),
        ];
    }
}

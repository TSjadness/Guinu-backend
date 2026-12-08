<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Catalog\AdminCouponService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    /** Listar cupons com filtros e paginação. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Coupons, PermissionAction::View);

        $paginator = AdminCouponService::listCoupons($request->query());

        return response()->json([
            'data' => $paginator->map(fn ($c) => AdminCouponService::formatCoupon($c))->values()->all(),
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /** Exibir detalhes de um cupom. */
    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Coupons, PermissionAction::View);

        return response()->json(['data' => AdminCouponService::getCoupon($id)]);
    }

    /** Criar cupom de desconto. */
    public function store(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Coupons, PermissionAction::Create);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'code' => ['required', 'string', 'min:3', 'max:24', 'regex:/^[A-Z0-9_-]+$/i'],
            'description' => ['nullable', 'max:160'],
            'type' => ['required', 'in:percent,fixed,free_shipping'],
            'value' => ['required', 'integer', 'min:0'],
            'minSubtotalCents' => ['nullable', 'integer', 'min:0'],
            'usageLimit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'perCustomerLimit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date'],
            'channel' => ['nullable', 'in:retail,wholesale,both'],
            'combinableWithPromotions' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:active,inactive'],
            'categoryIds' => ['nullable', 'array'],
            'categoryIds.*' => ['exists:categories,id'],
            'collectionIds' => ['nullable', 'array'],
            'collectionIds.*' => ['exists:collections,id'],
            'productIds' => ['nullable', 'array'],
            'productIds.*' => ['exists:products,id'],
        ]);

        return response()->json(['data' => AdminCouponService::createCoupon($data, $request->user())], 201);
    }

    /** Atualizar cupom. */
    public function update(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Coupons, PermissionAction::Edit);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:60'],
            'code' => ['sometimes', 'required', 'string', 'min:3', 'max:24', 'regex:/^[A-Z0-9_-]+$/i'],
            'description' => ['nullable', 'max:160'],
            'type' => ['sometimes', 'required', 'in:percent,fixed,free_shipping'],
            'value' => ['integer', 'min:0'],
            'minSubtotalCents' => ['nullable', 'integer', 'min:0'],
            'usageLimit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'perCustomerLimit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date'],
            'channel' => ['nullable', 'in:retail,wholesale,both'],
            'combinableWithPromotions' => ['nullable', 'boolean'],
            'status' => ['nullable', 'in:active,inactive'],
            'categoryIds' => ['nullable', 'array'],
            'categoryIds.*' => ['exists:categories,id'],
            'collectionIds' => ['nullable', 'array'],
            'collectionIds.*' => ['exists:collections,id'],
            'productIds' => ['nullable', 'array'],
            'productIds.*' => ['exists:products,id'],
        ]);

        return response()->json(['data' => AdminCouponService::updateCoupon($id, $data, $request->user())]);
    }

    /** Alterar status do cupom. */
    public function setStatus(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Coupons, PermissionAction::Edit);

        $request->validate(['status' => ['required', 'in:active,inactive']]);

        return response()->json(['data' => AdminCouponService::setStatus($id, $request->input('status'), $request->user())]);
    }

    /** Excluir cupom. */
    public function destroy(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Coupons, PermissionAction::Delete);

        AdminCouponService::deleteCoupon($id, $request->user());

        return response()->json(null, 204);
    }

    /** Listar categorias, coleções e produtos para escopo do cupom. */
    public function scopeOptions(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Coupons, PermissionAction::View);

        return response()->json(['data' => AdminCouponService::getScopeOptions()]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Inventory\AdminInventoryService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class InventoryController extends Controller
{
    /** Listar inventário com filtros por produto e status de estoque. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Inventory, PermissionAction::View);

        $items = AdminInventoryService::listInventory($request->query());

        return response()->json(['data' => $items->map(function ($inv) {
            $variant = $inv->variant;
            $product = $variant?->product;
            $color = $product?->colors->firstWhere('code', $variant?->color_code);
            $image = $product?->images->firstWhere('color_code', $variant?->color_code)?->src
                ?? $product?->images->sortBy('sort_order')->first()?->src;

            return [
                'variantId' => $inv->variant_id,
                'sku' => $inv->sku,
                'productId' => $inv->product_id,
                'productName' => $product?->name,
                'colorName' => $color?->name ?? $variant?->color_code,
                'colorHex' => $color?->hex,
                'size' => $variant?->size,
                'image' => $image,
                'onHand' => $inv->on_hand,
                'reserved' => $inv->reserved,
                'available' => $inv->available,
                'minStock' => $inv->min_stock,
                'active' => (bool) ($variant?->active ?? true),
                'level' => $inv->available <= 0 ? 'out' : ($inv->available <= $inv->min_stock ? 'low' : 'ok'),
                'updatedAt' => $inv->updated_at?->toISOString(),
            ];
        })->all()]);
    }

    /** Listar movimentos de estoque de uma variante. */
    public function movements(string $variantId, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Inventory, PermissionAction::View);

        $limit = min((int) $request->query('limit', 50), 200);
        $movements = AdminInventoryService::listMovements($variantId, $limit);

        return response()->json(['data' => $movements->map(fn ($m) => [
            'id' => $m->id,
            'type' => $m->type->value,
            'qty' => $m->qty,
            'onHandAfter' => $m->on_hand_after,
            'reservedAfter' => $m->reserved_after,
            'reason' => $m->reason,
            'orderId' => $m->order_id,
            'createdAt' => $m->created_at->toISOString(),
        ])->all()]);
    }

    /** Registrar ajuste manual de estoque. */
    public function adjust(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Inventory, PermissionAction::Edit);

        $request->validate([
            'variantId' => ['required', 'string'],
            'mode' => ['required', Rule::in(['entry', 'exit', 'count'])],
            'qty' => ['required', 'integer', 'min:0', 'max:99999'],
            'reason' => ['required', 'string', 'max:160'],
            'minStock' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $qty = $request->integer('qty');
        $mode = $request->input('mode');
        if ($mode !== 'count' && $qty === 0) {
            abort(422, 'A quantidade deve ser maior que zero.');
        }

        $inv = AdminInventoryService::adjustStock($request->all(), $request->user());

        return response()->json(['data' => [
            'variantId' => $inv->variant_id,
            'sku' => $inv->sku,
            'onHand' => $inv->on_hand,
            'reserved' => $inv->reserved,
            'available' => $inv->available,
            'minStock' => $inv->min_stock,
        ]]);
    }

    /** Criar item de inventário para uma variante. */
    public function store(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Inventory, PermissionAction::Create);

        $request->validate([
            'variantId' => ['required', 'string'],
            'minStock' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $inv = AdminInventoryService::createRecord($request->input('variantId'), $request->integer('minStock'));

        return response()->json(['data' => [
            'variantId' => $inv->variant_id,
            'sku' => $inv->sku,
            'onHand' => $inv->on_hand,
            'available' => $inv->available,
            'minStock' => $inv->min_stock,
        ]], 201);
    }

    /** Atualizar configurações de inventário de uma variante. */
    public function update(string $variantId, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Inventory, PermissionAction::Edit);

        $request->validate([
            'minStock' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'active' => ['nullable', 'boolean'],
        ]);

        $inv = AdminInventoryService::updateRecord($variantId, $request->all());

        return response()->json(['data' => [
            'variantId' => $inv->variant_id,
            'minStock' => $inv->min_stock,
            'active' => (bool) ($inv->variant?->active ?? true),
        ]]);
    }

    /** Remover inventário de uma variante. */
    public function destroy(string $variantId, Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Inventory, PermissionAction::Delete);

        AdminInventoryService::deleteRecord($variantId);

        return response()->noContent();
    }
}

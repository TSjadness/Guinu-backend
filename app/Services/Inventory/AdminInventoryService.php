<?php

namespace App\Services\Inventory;

use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\InventoryItem;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminInventoryService
{
    public static function listInventory(array $filters = []): Collection
    {
        $q = InventoryItem::with(['variant.product.colors', 'variant.product.images']);

        if (! empty($filters['q'])) {
            $search = $filters['q'];
            $q->where(function ($w) use ($search): void {
                $w->where('sku', 'like', "%{$search}%")
                    ->orWhereHas('variant.product', fn ($p) => $p->where('name', 'like', "%{$search}%"));
            });
        }

        if (! empty($filters['level'])) {
            $q->where(function ($w) use ($filters): void {
                match ($filters['level']) {
                    'out' => $w->whereRaw('on_hand - reserved <= 0'),
                    'low' => $w->whereRaw('on_hand - reserved > 0 AND on_hand - reserved <= min_stock'),
                    'ok' => $w->whereRaw('on_hand - reserved > min_stock'),
                    default => null,
                };
            });
        }

        if (! empty($filters['productId'])) {
            $q->where('product_id', $filters['productId']);
        }

        if (empty($filters['includeInactive'])) {
            $q->whereHas('variant', fn ($v) => $v->where('active', true));
        }

        return $q->orderBy('sku')->get();
    }

    public static function listMovements(string $variantId, int $limit = 50): Collection
    {
        return StockMovement::where('variant_id', $variantId)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    public static function adjustStock(array $data, User $actor): InventoryItem
    {
        return DB::transaction(function () use ($data, $actor) {
            $inv = InventoryItem::where('variant_id', $data['variantId'])
                ->lockForUpdate()
                ->first();

            if (! $inv) {
                throw DomainException::notFound('Registro de estoque não encontrado.');
            }

            $mode = $data['mode'];
            $qty = (int) $data['qty'];
            $reason = $data['reason'];
            $minStock = $data['minStock'] ?? null;

            $oldOnHand = $inv->on_hand;

            $newOnHand = match ($mode) {
                'entry' => $oldOnHand + $qty,
                'exit' => max(0, $oldOnHand - $qty),
                'count' => $qty,
                default => throw DomainException::validation("Modo inválido: {$mode}."),
            };

            $diff = $newOnHand - $oldOnHand;

            $inv->on_hand = $newOnHand;
            if ($minStock !== null) {
                $inv->min_stock = (int) $minStock;
            }
            $inv->save();

            StockMovement::create([
                'variant_id' => $data['variantId'],
                'product_id' => $inv->product_id,
                'sku' => $inv->sku,
                'type' => StockMovementType::Adjust->value,
                'qty' => $diff,
                'on_hand_after' => $newOnHand,
                'reserved_after' => $inv->reserved,
                'reason' => $reason,
                'user_id' => $actor->id,
                'idempotency_key' => 'manual:'.(string) Str::uuid(),
            ]);

            return $inv;
        });
    }

    public static function createRecord(string $variantId, ?int $minStock = null): InventoryItem
    {
        $variant = ProductVariant::find($variantId);
        if (! $variant) {
            throw DomainException::notFound('Variação não encontrada.');
        }

        if (InventoryItem::where('variant_id', $variantId)->exists()) {
            throw DomainException::conflict('Já existe um registro de estoque para esta variação.');
        }

        return InventoryItem::create([
            'variant_id' => $variantId,
            'product_id' => $variant->product_id,
            'sku' => $variant->sku,
            'on_hand' => 0,
            'reserved' => 0,
            'min_stock' => $minStock ?? 0,
        ]);
    }

    public static function updateRecord(string $variantId, array $data): InventoryItem
    {
        $inv = InventoryItem::where('variant_id', $variantId)->first();
        if (! $inv) {
            throw DomainException::notFound('Registro de estoque não encontrado.');
        }

        if (isset($data['minStock'])) {
            $inv->update(['min_stock' => (int) $data['minStock']]);
            // Mínimo também fica na variação (exibido no cadastro do produto).
            $inv->variant?->update(['min_stock' => (int) $data['minStock']]);
        }

        // `active` é atributo da variação (inventory_items não tem essa coluna).
        if (isset($data['active'])) {
            $inv->variant?->update(['active' => (bool) $data['active']]);
        }

        return $inv->fresh(['variant']);
    }

    public static function deleteRecord(string $variantId): void
    {
        $inv = InventoryItem::where('variant_id', $variantId)->first();
        if (! $inv) {
            throw DomainException::notFound('Registro de estoque não encontrado.');
        }

        $inv->delete();
    }
}

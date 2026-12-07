<?php

namespace App\Services\Inventory;

use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\AdminNotification;
use App\Models\InventoryItem;
use App\Models\StockMovement;
use App\Models\StockReservation;
use Carbon\Carbon;

class InventoryService
{
    public static function reserve(string $orderId, string $variantId, int $qty, Carbon $expiresAt): void
    {
        $idempotencyKey = "reserve:{$orderId}:{$variantId}";

        if (StockMovement::where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        $inv = InventoryItem::where('variant_id', $variantId)->lockForUpdate()->first();

        if (! $inv) {
            throw DomainException::outOfStock('Produto sem registro de estoque.');
        }

        $available = $inv->on_hand - $inv->reserved;
        if ($available < $qty) {
            throw DomainException::outOfStock("Restam apenas {$available} unidade(s) disponível(is).");
        }

        $newReserved = $inv->reserved + $qty;
        $inv->reserved = $newReserved;
        $inv->touch();
        $inv->save();

        StockMovement::create([
            'variant_id' => $variantId,
            'product_id' => $inv->product_id,
            'sku' => $inv->sku,
            'type' => StockMovementType::Reserve->value,
            'qty' => $qty,
            'on_hand_after' => $inv->on_hand,
            'reserved_after' => $newReserved,
            'order_id' => $orderId,
            'idempotency_key' => $idempotencyKey,
        ]);

        StockReservation::create([
            'order_id' => $orderId,
            'variant_id' => $variantId,
            'qty' => $qty,
            'status' => 'active',
            'expires_at' => $expiresAt,
        ]);
    }

    public static function release(string $orderId, string $variantId): void
    {
        $idempotencyKey = "release:{$orderId}:{$variantId}";

        if (StockMovement::where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        $reservations = StockReservation::where('order_id', $orderId)
            ->where('variant_id', $variantId)
            ->where('status', 'active')
            ->get();

        $totalQty = $reservations->sum('qty');
        if ($totalQty === 0) {
            return;
        }

        $inv = InventoryItem::where('variant_id', $variantId)->lockForUpdate()->first();
        if (! $inv) {
            return;
        }

        $newReserved = max(0, $inv->reserved - $totalQty);
        $inv->reserved = $newReserved;
        $inv->touch();
        $inv->save();

        StockMovement::create([
            'variant_id' => $variantId,
            'product_id' => $inv->product_id,
            'sku' => $inv->sku,
            'type' => StockMovementType::Release->value,
            'qty' => $totalQty,
            'on_hand_after' => $inv->on_hand,
            'reserved_after' => $newReserved,
            'order_id' => $orderId,
            'idempotency_key' => $idempotencyKey,
        ]);

        $reservations->each(fn ($r) => $r->update(['status' => 'released']));
    }

    public static function consume(string $orderId, string $variantId, int $qty): void
    {
        $idempotencyKey = "out:{$orderId}:{$variantId}";

        if (StockMovement::where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        $inv = InventoryItem::where('variant_id', $variantId)->lockForUpdate()->first();
        if (! $inv) {
            return;
        }

        $newOnHand = max(0, $inv->on_hand - $qty);
        $newReserved = max(0, $inv->reserved - $qty);
        $inv->on_hand = $newOnHand;
        $inv->reserved = $newReserved;
        $inv->touch();
        $inv->save();

        StockMovement::create([
            'variant_id' => $variantId,
            'product_id' => $inv->product_id,
            'sku' => $inv->sku,
            'type' => StockMovementType::Out->value,
            'qty' => $qty,
            'on_hand_after' => $newOnHand,
            'reserved_after' => $newReserved,
            'order_id' => $orderId,
            'idempotency_key' => $idempotencyKey,
        ]);

        StockReservation::where('order_id', $orderId)
            ->where('variant_id', $variantId)
            ->where('status', 'active')
            ->update(['status' => 'consumed']);

        // Alert low stock if available <= minStock
        $available = $newOnHand - $newReserved;
        if ($available <= $inv->min_stock) {
            static::notifyLowStock($inv, $available);
        }
    }

    public static function returnStock(string $orderId, string $variantId, int $qty): void
    {
        $idempotencyKey = "return:{$orderId}:{$variantId}";

        if (StockMovement::where('idempotency_key', $idempotencyKey)->exists()) {
            return;
        }

        $inv = InventoryItem::where('variant_id', $variantId)->lockForUpdate()->first();
        if (! $inv) {
            return;
        }

        $newOnHand = $inv->on_hand + $qty;
        $inv->on_hand = $newOnHand;
        $inv->touch();
        $inv->save();

        StockMovement::create([
            'variant_id' => $variantId,
            'product_id' => $inv->product_id,
            'sku' => $inv->sku,
            'type' => StockMovementType::Return->value,
            'qty' => $qty,
            'on_hand_after' => $newOnHand,
            'reserved_after' => $inv->reserved,
            'order_id' => $orderId,
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    private static function notifyLowStock(InventoryItem $inv, int $available): void
    {
        $dedupeKey = "low_stock:{$inv->variant_id}:{$available}";

        if (AdminNotification::where('dedupe_key', $dedupeKey)->exists()) {
            return;
        }

        AdminNotification::create([
            'kind' => 'low_stock',
            'title' => 'Estoque baixo',
            'message' => "SKU {$inv->sku}: apenas {$available} unidade(s) disponível(is).",
            'dedupe_key' => $dedupeKey,
        ]);
    }
}

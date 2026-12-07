<?php

namespace App\Services\Catalog;

use App\Models\Product;
use Illuminate\Support\Collection;

class ProductSummaryBuilder
{
    /**
     * Build ProductSummary array from a loaded Product model.
     * Requires eager-loaded: colors, images, variants.inventoryItem, category
     */
    public static function build(Product $product, array $paymentsSettings): array
    {
        $pricing = PricingService::effectivePrice(
            $product->price_cents,
            null, // variant price used per-variant; for card use product price
            $product->promotion_price_cents,
            $product->promotion_starts_at,
            $product->promotion_ends_at,
        );

        $priceCents = $pricing['priceCents'];
        $pixDiscountPercent = (float) ($paymentsSettings['pixDiscountPercent'] ?? 5);
        $pixPriceCents = PricingService::pixPrice($priceCents, $pixDiscountPercent);
        $installment = PricingService::bestInstallment($priceCents, $paymentsSettings);

        // Compute available stock per variant
        $availableByVariantId = [];
        $totalAvailable = 0;
        foreach ($product->variants as $variant) {
            if (! $variant->active) {
                continue;
            }
            $inv = $variant->inventoryItem;
            $available = $inv ? max(0, $inv->on_hand - $inv->reserved) : 0;
            $availableByVariantId[$variant->id] = $available;
            $totalAvailable += $available;
        }

        // Available per color
        $availableByColor = [];
        foreach ($product->variants as $variant) {
            if (! $variant->active) {
                continue;
            }
            $avail = $availableByVariantId[$variant->id] ?? 0;
            $availableByColor[$variant->color_code] = ($availableByColor[$variant->color_code] ?? 0) + $avail;
        }

        // Images grouped by color code
        $imagesByColor = $product->images->groupBy('color_code');

        $colors = $product->colors->map(function ($color) use ($availableByColor, $imagesByColor): array {
            $colorImages = $imagesByColor->get($color->code, collect());
            $sortedImages = $colorImages->sortBy('sort_order')->values();

            $image = $sortedImages->get(0)?->src;
            $hoverImage = $sortedImages->get(1)?->src;

            return [
                'code' => $color->code,
                'name' => $color->name,
                'hex' => $color->hex,
                'image' => $image,
                'hoverImage' => $hoverImage,
                'available' => ($availableByColor[$color->code] ?? 0) > 0,
            ];
        })->values()->all();

        // Product-level image (first color's first image, or first image overall)
        $firstColorImage = null;
        $firstHoverImage = null;
        if (! empty($colors)) {
            $firstColorCode = $colors[0]['code'];
            $firstColorImages = $imagesByColor->get($firstColorCode, collect())->sortBy('sort_order')->values();
            $firstColorImage = $firstColorImages->get(0)?->src;
            $firstHoverImage = $firstColorImages->get(1)?->src;
        }
        if ($firstColorImage === null) {
            $allImages = $product->images->sortBy('sort_order')->values();
            $firstColorImage = $allImages->get(0)?->src;
            $firstHoverImage = $allImages->get(1)?->src;
        }

        $firstImage = $product->images->sortBy('sort_order')->first();

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'name' => $product->name,
            'categoryName' => $product->category?->name,
            'categorySlug' => $product->category?->slug,
            'priceCents' => $priceCents,
            'compareAtCents' => $pricing['compareAtCents'],
            'pixPriceCents' => $pixPriceCents,
            'installment' => $installment,
            'colors' => $colors,
            'image' => $firstColorImage,
            'imageAlt' => $firstImage?->alt ?? $product->name,
            'hoverImage' => $firstHoverImage,
            'isNew' => (bool) $product->is_new,
            'onSale' => $pricing['onSale'],
            'soldOut' => $totalAvailable === 0,
            'lowStock' => $totalAvailable > 0 && $totalAvailable <= 5,
        ];
    }

    /** Build from a collection of Products (eager-loaded) */
    public static function buildMany(Collection $products, array $paymentsSettings): array
    {
        return $products->map(fn ($p) => static::build($p, $paymentsSettings))->all();
    }
}

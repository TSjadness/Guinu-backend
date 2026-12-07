<?php

namespace App\Services\Cart;

use App\Models\ProductVariant;
use App\Services\Catalog\PricingService;
use App\Services\Catalog\SettingsService;
use App\Support\Money;

class CartPricingService
{
    /**
     * Price a cart and return PricedCart with issues.
     *
     * @param  array<array{variantId:string,qty:int,seenPriceCents?:int|null}>  $rawLines
     * @return array{
     *   lines:array,
     *   issues:array,
     *   coupon:array|null,
     *   couponError:string|null,
     *   subtotalCents:int,
     *   discountCents:int,
     *   productsTotalCents:int,
     *   shippingCents:int,
     *   freeShipping:bool,
     *   baseTotalCents:int,
     *   pixDiscountCents:int,
     *   installmentOptions:array,
     *   blockingIssues:bool,
     * }
     */
    public static function price(
        array $rawLines,
        ?string $couponCode,
        int $shippingCents = 0,
        bool $freeShipping = false,
        string $channel = 'retail',
        ?string $customerKey = null,
    ): array {
        // Deduplicate lines by variantId (sum qty)
        $merged = [];
        foreach ($rawLines as $line) {
            $vid = $line['variantId'];
            if (! isset($merged[$vid])) {
                $merged[$vid] = ['variantId' => $vid, 'qty' => 0, 'seenPriceCents' => $line['seenPriceCents'] ?? null];
            }
            $merged[$vid]['qty'] += max(0, (int) ($line['qty'] ?? 1));
        }
        $rawLines = array_values($merged);

        $variantIds = array_column($rawLines, 'variantId');

        $variants = ProductVariant::whereIn('id', $variantIds)
            ->with([
                'inventoryItem',
                'product.category.parent',
                'product.collections',
            ])
            ->get()
            ->keyBy('id');

        $internalLines = [];
        $issues = [];

        foreach ($rawLines as $raw) {
            $vid = $raw['variantId'];
            $qty = max(1, min(99, (int) ($raw['qty'] ?? 1)));

            $variant = $variants->get($vid);

            if (! $variant || ! $variant->product) {
                $issues[] = ['variantId' => $vid, 'type' => 'removed', 'message' => 'Um produto foi removido da sua sacola.'];

                continue;
            }

            $product = $variant->product;
            $category = $product->category;

            $isActive = $product->status->value === 'active';
            $notWholesale = $product->channel->value !== 'wholesale';
            $variantActive = (bool) $variant->active;
            $categoryActive = $category && $category->status->value === 'active';

            if (! $isActive || ! $notWholesale || ! $variantActive || ! $categoryActive) {
                $issues[] = [
                    'variantId' => $variant->id,
                    'type' => 'removed',
                    'message' => "O produto \"{$product->name}\" foi removido da sua sacola.",
                ];

                continue;
            }

            $inv = $variant->inventoryItem;
            $available = $inv ? max(0, (int) $inv->on_hand - (int) $inv->reserved) : 0;

            if ($available === 0) {
                $issues[] = [
                    'variantId' => $variant->id,
                    'type' => 'unavailable',
                    'message' => "O produto \"{$product->name}\" esgotou.",
                ];

                continue;
            }

            $finalQty = $qty;
            if ($qty > $available) {
                $finalQty = $available;
                $issues[] = [
                    'variantId' => $variant->id,
                    'type' => 'qty_reduced',
                    'newQty' => $finalQty,
                    'message' => "O produto \"{$product->name}\" tem apenas {$finalQty} unidade(s) disponível(is). Ajustamos a quantidade.",
                ];
            }

            $pricing = PricingService::effectivePrice(
                $product->price_cents,
                $variant->price_cents,
                $product->promotion_price_cents,
                $product->promotion_starts_at,
                $product->promotion_ends_at,
            );

            $unitPriceCents = $pricing['priceCents'];
            $listPriceCents = $pricing['compareAtCents'] ?? $unitPriceCents;

            $seenPrice = $raw['seenPriceCents'] ?? null;
            if ($seenPrice !== null && $seenPrice !== $unitPriceCents) {
                $direction = $unitPriceCents < $seenPrice ? 'baixou' : 'mudou';
                $issues[] = [
                    'variantId' => $variant->id,
                    'type' => 'price_changed',
                    'message' => "O preço de \"{$product->name}\" {$direction}.",
                ];
            }

            $internalLines[] = [
                'variantId' => $variant->id,
                'productId' => $product->id,
                'productName' => $product->name,
                'sku' => $variant->sku,
                'colorCode' => $variant->color_code,
                'colorName' => null,
                'size' => $variant->size,
                'image' => null,
                'qty' => $finalQty,
                'unitPriceCents' => $unitPriceCents,
                'listPriceCents' => $listPriceCents,
                'totalCents' => $unitPriceCents * $finalQty,
                'onSale' => $pricing['onSale'],
                'costCents' => (int) ($product->cost_cents ?? 0),
                '_product' => $product,
            ];
        }

        $subtotalCents = (int) array_sum(array_column($internalLines, 'totalCents'));

        $couponResult = null;
        $couponError = null;
        $discountCents = 0;
        $lineDiscounts = [];

        if ($couponCode && ! empty($internalLines)) {
            $couponResult = CouponService::validate(
                code: $couponCode,
                channel: $channel,
                pricedLines: $internalLines,
                subtotalCents: $subtotalCents,
                customerKey: $customerKey,
            );

            if ($couponResult['valid']) {
                $discountCents = $couponResult['discountCents'];
                $lineDiscounts = $couponResult['lineDiscounts'];
                if ($couponResult['freeShipping']) {
                    $freeShipping = true;
                    $shippingCents = 0;
                }
            } else {
                $couponError = $couponResult['error'];
                $couponResult = null;
            }
        }

        $lines = array_map(function ($l) use ($lineDiscounts) {
            return [
                'variantId' => $l['variantId'],
                'productId' => $l['productId'],
                'productName' => $l['productName'],
                'sku' => $l['sku'],
                'colorCode' => $l['colorCode'],
                'colorName' => $l['colorName'],
                'size' => $l['size'],
                'image' => $l['image'],
                'qty' => $l['qty'],
                'unitPriceCents' => $l['unitPriceCents'],
                'listPriceCents' => $l['listPriceCents'],
                'totalCents' => $l['totalCents'],
                'onSale' => $l['onSale'],
                'discountCents' => $lineDiscounts[$l['variantId']] ?? 0,
                'costCents' => $l['costCents'],
            ];
        }, $internalLines);

        $productsTotalCents = $subtotalCents - $discountCents;
        $baseTotalCents = $productsTotalCents + $shippingCents;

        $payments = SettingsService::payments();
        $pixDiscountPercent = (float) ($payments['pixDiscountPercent'] ?? 5);
        $pixDiscountCents = Money::percentOf($productsTotalCents, $pixDiscountPercent);

        $installmentOptions = PricingService::installments($baseTotalCents, $payments);

        $blockingIssues = ! empty(array_filter(
            $issues,
            fn ($i) => in_array($i['type'], ['removed', 'unavailable', 'qty_reduced'])
        ));

        $couponOutput = null;
        if ($couponResult) {
            $couponOutput = [
                'code' => $couponResult['coupon']->code,
                'type' => $couponResult['coupon']->type->value,
                'discountCents' => $discountCents,
                'freeShipping' => $couponResult['freeShipping'],
                'freeShippingMethod' => $couponResult['freeShippingMethod'] ?? null,
            ];
        }

        return [
            'lines' => $lines,
            'issues' => $issues,
            'coupon' => $couponOutput,
            'couponError' => $couponError,
            'subtotalCents' => $subtotalCents,
            'discountCents' => $discountCents,
            'productsTotalCents' => $productsTotalCents,
            'shippingCents' => $shippingCents,
            'freeShipping' => $freeShipping,
            'baseTotalCents' => $baseTotalCents,
            'pixDiscountCents' => $pixDiscountCents,
            'installmentOptions' => $installmentOptions,
            'blockingIssues' => $blockingIssues,
        ];
    }

    /** Compute final total based on payment method and installments. */
    public static function computeTotal(array $pricedCart, string $paymentMethod, int $installments = 1): int
    {
        if ($paymentMethod === 'pix') {
            return $pricedCart['baseTotalCents'] - $pricedCart['pixDiscountCents'];
        }

        if (in_array($paymentMethod, ['credit_card', 'debit_card']) && $installments > 1) {
            $option = collect($pricedCart['installmentOptions'])->firstWhere('count', $installments);
            if ($option && ! $option['interestFree']) {
                return (int) $option['totalCents'];
            }
        }

        return $pricedCart['baseTotalCents'];
    }
}

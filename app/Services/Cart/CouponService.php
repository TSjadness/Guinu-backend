<?php

namespace App\Services\Cart;

use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\Product;
use App\Services\Catalog\SettingsService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;

class CouponService
{
    /**
     * Validate a coupon against all §7.6 rules.
     *
     * @param  array<array{variantId:string,productId:string,totalCents:int,onSale:bool,_product:Product}>  $pricedLines
     * @return array{valid:bool,coupon?:Coupon,discountCents?:int,lineDiscounts?:array<string,int>,freeShipping?:bool,freeShippingMethod?:string|null,error?:string}
     */
    public static function validate(
        string $code,
        string $channel,
        array $pricedLines,
        int $subtotalCents,
        ?string $customerKey,
    ): array {
        $code = strtoupper(trim(str_replace(' ', '', $code)));

        /** @var Coupon|null $coupon */
        $coupon = Coupon::with(['categories', 'collections', 'products'])
            ->where('code', $code)
            ->first();

        if (! $coupon || $coupon->status->value !== 'active') {
            return ['valid' => false, 'error' => 'Cupom inválido ou inativo.'];
        }

        $now = now();

        if ($coupon->starts_at && $now->lt($coupon->starts_at)) {
            return ['valid' => false, 'error' => 'Este cupom ainda não está valendo.'];
        }

        if ($coupon->ends_at && $now->gt($coupon->ends_at)) {
            return ['valid' => false, 'error' => 'Este cupom expirou.'];
        }

        if ($coupon->channel === 'wholesale' && $channel !== 'wholesale') {
            return ['valid' => false, 'error' => 'Cupom exclusivo para pedidos de atacado.'];
        }

        if ($coupon->channel === 'retail' && $channel !== 'retail') {
            return ['valid' => false, 'error' => 'Cupom válido só no varejo.'];
        }

        if ($coupon->usage_limit !== null) {
            $used = $coupon->usages()->whereIn('status', ['reserved', 'confirmed'])->count();
            if ($used >= $coupon->usage_limit) {
                return ['valid' => false, 'error' => 'Este cupom atingiu o limite de usos.'];
            }
        }

        if ($coupon->per_customer_limit !== null && $customerKey !== null) {
            $customerUsed = $coupon->usages()
                ->where('customer_key', $customerKey)
                ->whereIn('status', ['reserved', 'confirmed'])
                ->count();
            if ($customerUsed >= $coupon->per_customer_limit) {
                return ['valid' => false, 'error' => 'Você já usou este cupom o número máximo de vezes.'];
            }
        }

        if ($coupon->min_subtotal_cents > 0 && $subtotalCents < $coupon->min_subtotal_cents) {
            $minR = number_format($coupon->min_subtotal_cents / 100, 2, ',', '.');

            return ['valid' => false, 'error' => "Cupom válido para compras a partir de R\$ {$minR}."];
        }

        $couponCategoryIds = $coupon->categories->pluck('id')->all();
        $couponCollectionIds = $coupon->collections->pluck('id')->all();
        $couponProductIds = $coupon->products->pluck('id')->all();
        $hasScopeFilter = ! empty($couponCategoryIds) || ! empty($couponCollectionIds) || ! empty($couponProductIds);

        $eligibleLines = [];
        $allInPromo = true;

        foreach ($pricedLines as $line) {
            $product = $line['_product'];
            $onSale = $line['onSale'];

            if (! $coupon->combinable_with_promotions && $onSale) {
                continue;
            }
            $allInPromo = false;

            if ($hasScopeFilter) {
                $eligible = false;

                if (! empty($couponProductIds) && in_array($product->id, $couponProductIds)) {
                    $eligible = true;
                }

                if (! $eligible && ! empty($couponCategoryIds)) {
                    $eligible = static::productMatchesCategories($product, $coupon->categories, $onSale);
                }

                if (! $eligible && ! empty($couponCollectionIds)) {
                    $productCollectionIds = $product->collections->pluck('id')->all();
                    $eligible = ! empty(array_intersect($productCollectionIds, $couponCollectionIds));
                }

                if (! $eligible) {
                    continue;
                }
            }

            $eligibleLines[] = $line;
        }

        if (empty($eligibleLines)) {
            if ($allInPromo && ! $coupon->combinable_with_promotions) {
                return ['valid' => false, 'error' => 'Este cupom não vale para produtos em promoção.'];
            }

            return ['valid' => false, 'error' => 'Nenhum produto da sacola é elegível para este cupom.'];
        }

        $lineDiscounts = [];
        $freeShipping = false;
        $freeShippingMethod = null;
        $discountCents = 0;

        if ($coupon->type === CouponType::Percent) {
            foreach ($eligibleLines as $line) {
                $lineDis = Money::percentOf($line['totalCents'], $coupon->value);
                $lineDiscounts[$line['variantId']] = $lineDis;
                $discountCents += $lineDis;
            }
        } elseif ($coupon->type === CouponType::Fixed) {
            $eligibleTotal = array_sum(array_column($eligibleLines, 'totalCents'));
            $totalDiscount = min($coupon->value, $eligibleTotal);
            $weights = array_column($eligibleLines, 'totalCents');
            $allocations = Money::allocateProportionally($totalDiscount, $weights);
            foreach ($eligibleLines as $i => $line) {
                $lineDiscounts[$line['variantId']] = $allocations[$i];
                $discountCents += $allocations[$i];
            }
        } elseif ($coupon->type === CouponType::FreeShipping) {
            $freeShipping = true;
            $freeShippingMethod = SettingsService::shipping()['freeShipping']['method'] ?? 'pac';
        }

        return [
            'valid' => true,
            'coupon' => $coupon,
            'discountCents' => $discountCents,
            'lineDiscounts' => $lineDiscounts,
            'freeShipping' => $freeShipping,
            'freeShippingMethod' => $freeShippingMethod,
        ];
    }

    private static function productMatchesCategories(
        Product $product,
        Collection $couponCategories,
        bool $onSale,
    ): bool {
        foreach ($couponCategories as $cat) {
            if ($cat->id === $product->category_id) {
                return true;
            }

            if ($product->category && $product->category->parent_id === $cat->id) {
                return true;
            }

            if ($cat->rule === 'new_arrivals' && $product->is_new) {
                return true;
            }

            if ($cat->rule === 'on_sale' && $onSale) {
                return true;
            }
        }

        return false;
    }
}

<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Consulta pública de cupom por código (loja). Devolve o cupom no formato do
 * frontend + a contagem de uso, para a sacola aplicar o desconto localmente
 * (mesma lógica de `priceCart`). A validação de regras/datas é feita no cliente
 * e, de forma autoritativa, na criação do pedido.
 */
class CouponLookupController extends Controller
{
    public function __invoke(string $code, Request $request): JsonResponse
    {
        $coupon = Coupon::with(['categories:id', 'collections:id', 'products:id'])
            ->whereRaw('UPPER(code) = ?', [mb_strtoupper(trim($code))])
            ->first();

        if (! $coupon) {
            abort(404, 'Cupom não encontrado.');
        }

        $user = $request->user();
        $customerKey = $user instanceof Customer ? $user->id : null;

        $usages = $coupon->usages()->where('status', '!=', 'voided');
        $total = (clone $usages)->count();
        $byCustomer = $customerKey ? (clone $usages)->where('customer_key', $customerKey)->count() : 0;

        return response()->json(['data' => [
            'coupon' => [
                'id' => $coupon->id,
                'createdAt' => $coupon->created_at?->toISOString(),
                'updatedAt' => $coupon->updated_at?->toISOString(),
                'code' => $coupon->code,
                'name' => $coupon->name,
                'description' => $coupon->description ?? '',
                'type' => $coupon->type->value,
                'value' => (int) $coupon->value,
                'minSubtotalCents' => (int) $coupon->min_subtotal_cents,
                'usageLimit' => $coupon->usage_limit,
                'perCustomerLimit' => $coupon->per_customer_limit,
                'startsAt' => $coupon->starts_at?->toISOString(),
                'endsAt' => $coupon->ends_at?->toISOString(),
                'categoryIds' => $coupon->categories->pluck('id')->all(),
                'collectionIds' => $coupon->collections->pluck('id')->all(),
                'productIds' => $coupon->products->pluck('id')->all(),
                'channel' => $coupon->channel,
                'combinableWithPromotions' => (bool) $coupon->combinable_with_promotions,
                'status' => $coupon->status->value,
            ],
            'usage' => ['total' => $total, 'byCustomer' => $byCustomer],
        ]]);
    }
}

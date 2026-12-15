<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\SavedCart;
use App\Models\SavedCartLine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SavedCartController extends Controller
{
    /** Retornar carrinho salvo. */
    public function show(Request $request): JsonResponse
    {
        $customer = $request->user();
        $cart = $customer->savedCart()->with('lines')->first();

        return response()->json(['data' => $this->cartToArray($cart)]);
    }

    /** Atualizar carrinho salvo. */
    public function update(Request $request): JsonResponse
    {
        $request->validate([
            'couponCode' => ['nullable', 'string', 'max:24'],
            // present (não required): sacola vazia é válida (limpar o carrinho salvo).
            'lines' => ['present', 'array', 'max:50'],
            'lines.*.variantId' => ['required', 'uuid'],
            'lines.*.productId' => ['required', 'uuid'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:10'],
            'lines.*.seenPriceCents' => ['nullable', 'integer', 'min:0'],
        ]);

        $customer = $request->user();

        SavedCart::updateOrCreate(
            ['customer_id' => $customer->id],
            ['coupon_code' => $request->couponCode, 'updated_at' => now()],
        );

        SavedCartLine::where('customer_id', $customer->id)->delete();

        foreach ($request->lines as $line) {
            SavedCartLine::create([
                'customer_id' => $customer->id,
                'variant_id' => $line['variantId'],
                'product_id' => $line['productId'],
                'qty' => min((int) $line['qty'], 10),
                'seen_price_cents' => $line['seenPriceCents'] ?? null,
            ]);
        }

        $cart = $customer->savedCart()->with('lines')->first();

        return response()->json(['data' => $this->cartToArray($cart)]);
    }

    /** Mesclar carrinho local com o carrinho salvo. */
    public function merge(Request $request): JsonResponse
    {
        $request->validate([
            'couponCode' => ['nullable', 'string', 'max:24'],
            'lines' => ['present', 'array'],
            'lines.*.variantId' => ['required', 'uuid'],
            'lines.*.productId' => ['required', 'uuid'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:10'],
            'lines.*.seenPriceCents' => ['nullable', 'integer', 'min:0'],
        ]);

        $customer = $request->user();
        $existing = SavedCartLine::where('customer_id', $customer->id)->get()->keyBy('variant_id');

        foreach ($request->lines as $line) {
            if (isset($existing[$line['variantId']])) {
                // Mescla = MAIOR quantidade (não soma): mesmo item nas duas sacolas quase
                // sempre significa uma peça. Soma tornava o merge não idempotente e a sacola
                // crescia a cada recarga (AccountSync mescla a cada montagem).
                $newQty = min(max((int) $existing[$line['variantId']]->qty, (int) $line['qty']), 10);
                // saved_cart_lines tem PK composta (customer_id + variant_id), sem `id`:
                // atualiza por query, pois o update da instância usaria `where id is null`.
                SavedCartLine::where('customer_id', $customer->id)
                    ->where('variant_id', $line['variantId'])
                    ->update(['qty' => $newQty]);
            } else {
                SavedCartLine::create([
                    'customer_id' => $customer->id,
                    'variant_id' => $line['variantId'],
                    'product_id' => $line['productId'],
                    'qty' => min((int) $line['qty'], 10),
                    'seen_price_cents' => $line['seenPriceCents'] ?? null,
                ]);
            }
        }

        // Keep max 50 lines
        $lines = SavedCartLine::where('customer_id', $customer->id)
            ->orderByDesc('added_at')
            ->get();
        if ($lines->count() > 50) {
            $variantIds = $lines->slice(50)->pluck('variant_id');
            SavedCartLine::where('customer_id', $customer->id)
                ->whereIn('variant_id', $variantIds)
                ->delete();
        }

        $cart = $customer->savedCart()->with('lines')->first();

        return response()->json(['data' => $this->cartToArray($cart)]);
    }

    private function cartToArray(?SavedCart $cart): array
    {
        if (! $cart) {
            return ['lines' => [], 'couponCode' => null];
        }

        return [
            'couponCode' => $cart->coupon_code,
            'lines' => $cart->lines->map(fn ($l) => [
                'variantId' => $l->variant_id,
                'productId' => $l->product_id,
                'qty' => $l->qty,
                'seenPriceCents' => $l->seen_price_cents,
                'addedAt' => $l->added_at?->toISOString(),
            ])->values(),
        ];
    }
}

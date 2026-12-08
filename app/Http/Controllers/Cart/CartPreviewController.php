<?php

namespace App\Http\Controllers\Cart;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Cart\CartPricingService;
use App\Services\Catalog\SettingsService;
use App\Services\Shipping\ShippingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartPreviewController extends Controller
{
    /** Calcular preview de preços, frete e descontos sem criar pedido. */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.variantId' => ['required', 'uuid'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'lines.*.seenPriceCents' => ['nullable', 'integer', 'min:0'],
            'couponCode' => ['nullable', 'string', 'max:40'],
            'zip' => ['nullable', 'string'],
            'shippingMethod' => ['nullable', 'string', 'in:pac,sedex'],
        ]);

        $shippingCents = 0;
        $freeShipping = false;
        $shippingOptions = [];
        $shippingError = null;

        if ($request->filled('zip')) {
            $zip = preg_replace('/\D/', '', $request->input('zip'));
            try {
                $quote = ShippingService::quote($zip, $request->input('lines', []), 0);
                $shippingOptions = $quote['options'];
            } catch (DomainException) {
                $shippingError = 'CEP inválido ou não atendido.';
            }
        }

        // Find selected shipping option price
        $selectedMethod = $request->input('shippingMethod');
        if ($selectedMethod && ! empty($shippingOptions)) {
            $opt = collect($shippingOptions)->firstWhere('method', $selectedMethod);
            if ($opt) {
                $shippingCents = (int) $opt['priceCents'];
                $freeShipping = (bool) $opt['free'];
            }
        }

        $user = $request->user();
        $customerKey = $user instanceof Customer ? $user->id : null;

        $cart = CartPricingService::price(
            rawLines: $request->input('lines', []),
            couponCode: $request->input('couponCode'),
            shippingCents: $shippingCents,
            freeShipping: $freeShipping,
            channel: 'retail',
            customerKey: $customerKey,
        );

        $payments = SettingsService::payments();
        $pixDiscountPercent = (float) ($payments['pixDiscountPercent'] ?? 5);

        return response()->json(['data' => [
            'lines' => $cart['lines'],
            'issues' => $cart['issues'],
            'coupon' => $cart['coupon'],
            'couponError' => $cart['couponError'],
            'shippingOptions' => $shippingOptions,
            'shippingError' => $shippingError,
            'subtotalCents' => $cart['subtotalCents'],
            'discountCents' => $cart['discountCents'],
            'productsTotalCents' => $cart['productsTotalCents'],
            'shippingCents' => $cart['shippingCents'],
            'freeShipping' => $cart['freeShipping'],
            'baseTotalCents' => $cart['baseTotalCents'],
            'pixDiscountCents' => $cart['pixDiscountCents'],
            'pixDiscountPercent' => $pixDiscountPercent,
            'pixTotalCents' => $cart['baseTotalCents'] - $cart['pixDiscountCents'],
            'installmentOptions' => $cart['installmentOptions'],
            'blockingIssues' => $cart['blockingIssues'],
        ]]);
    }
}

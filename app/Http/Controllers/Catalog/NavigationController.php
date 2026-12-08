<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\Catalog\SettingsService;
use Illuminate\Http\JsonResponse;

class NavigationController extends Controller
{
    /** Retornar menus e navegação do site. */
    public function __invoke(): JsonResponse
    {
        $payments = SettingsService::payments();
        $shippingSettings = SettingsService::shipping();
        $returnsSettings = SettingsService::returns();
        $checkoutSettings = SettingsService::checkout();
        $appearance = SettingsService::appearance();
        $main = SettingsService::main();

        $categories = Category::active()
            ->whereNull('parent_id')
            ->with(['children' => fn ($q) => $q->where('status', 'active')->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'children' => $c->children->map(fn ($child) => [
                    'id' => $child->id,
                    'name' => $child->name,
                    'slug' => $child->slug,
                ])->values()->all(),
            ])
            ->all();

        return response()->json(['data' => [
            'categories' => $categories,
            'announcements' => $appearance['announcements'] ?? [],
            'freeShippingMinCents' => (int) ($shippingSettings['freeShipping']['minSubtotalCents'] ?? 39900),
            'pixDiscountPercent' => (float) ($payments['pixDiscountPercent'] ?? 5),
            'returnsWindowDays' => (int) ($returnsSettings['windowDays'] ?? 30),
            'wholesaleEnabled' => (bool) ($main->wholesale['enabled'] ?? false),
            'guestCheckoutEnabled' => (bool) ($checkoutSettings['guestCheckout'] ?? true),
        ]]);
    }
}

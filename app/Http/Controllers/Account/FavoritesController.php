<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FavoritesController extends Controller
{
    /** Retornar favoritos do cliente. */
    public function show(Request $request): JsonResponse
    {
        $productIds = $request->user()->customer
            ->favoriteProducts()
            ->pluck('products.id')
            ->values();

        return response()->json(['data' => ['productIds' => $productIds]]);
    }

    /** Atualizar lista de favoritos. */
    public function update(Request $request): JsonResponse
    {
        $request->validate([
            'productIds' => ['required', 'array'],
            'productIds.*' => ['uuid'],
        ]);

        $customer = $request->user()->customer;
        $customer->favoriteProducts()->sync($request->productIds);

        return response()->json([
            'data' => ['productIds' => $request->productIds],
        ]);
    }

    /** Mesclar favoritos locais com os favoritos salvos. */
    public function merge(Request $request): JsonResponse
    {
        $request->validate([
            'productIds' => ['required', 'array'],
            'productIds.*' => ['uuid'],
        ]);

        $customer = $request->user()->customer;
        $existing = $customer->favoriteProducts()->pluck('products.id')->toArray();
        $merged = array_values(array_unique(array_merge($existing, $request->productIds)));

        $customer->favoriteProducts()->sync($merged);

        return response()->json(['data' => ['productIds' => $merged]]);
    }
}

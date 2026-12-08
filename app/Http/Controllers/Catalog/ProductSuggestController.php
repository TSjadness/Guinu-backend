<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Services\Catalog\CatalogQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductSuggestController extends Controller
{
    /** Sugestões rápidas de produtos para busca. */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'max:80']]);

        $suggestions = (new CatalogQuery)->suggest($request->input('q'));

        return response()->json(['data' => $suggestions]);
    }
}

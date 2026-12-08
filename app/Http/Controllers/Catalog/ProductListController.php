<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Services\Catalog\CatalogQuery;
use App\Services\Catalog\ProductSummaryBuilder;
use App\Services\Catalog\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductListController extends Controller
{
    /** Listar produtos com filtros e paginação. */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'tamanho' => ['nullable', 'string'],
            'cor' => ['nullable', 'string', 'max:40'],
            'colecao' => ['nullable', 'string', 'max:80'],
            'preco' => ['nullable', 'string', 'regex:/^\d+(-\d+)?$/'],
            'estoque' => ['nullable', 'in:0,1'],
            'ordem' => ['nullable', 'in:relevancia,lancamentos,mais-vendidos,menor-preco,maior-preco'],
            'pagina' => ['nullable', 'integer', 'min:1'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:50'],
            'ids' => ['nullable', 'string'],
        ]);

        $payments = SettingsService::payments();

        $result = (new CatalogQuery($request->all()))
            ->applyFilters()
            ->applyOrder()
            ->paginate();

        $items = ProductSummaryBuilder::buildMany($result['items'], $payments);

        return response()->json([
            'data' => $items,
            'meta' => [
                'page' => $result['page'],
                'perPage' => $result['perPage'],
                'total' => $result['total'],
                'pageCount' => $result['pageCount'],
            ],
            'facets' => $result['facets'],
        ]);
    }
}

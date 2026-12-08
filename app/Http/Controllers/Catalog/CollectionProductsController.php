<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Collection;
use App\Services\Catalog\CatalogQuery;
use App\Services\Catalog\ProductSummaryBuilder;
use App\Services\Catalog\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CollectionProductsController extends Controller
{
    /** Listar produtos de uma coleção. */
    public function __invoke(string $slug, Request $request): JsonResponse
    {
        $collection = Collection::live()->where('slug', $slug)->firstOrFail();

        $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'tamanho' => ['nullable', 'string'],
            'cor' => ['nullable', 'string', 'max:40'],
            'preco' => ['nullable', 'string', 'regex:/^\d+(-\d+)?$/'],
            'estoque' => ['nullable', 'in:0,1'],
            'ordem' => ['nullable', 'in:relevancia,lancamentos,mais-vendidos,menor-preco,maior-preco'],
            'pagina' => ['nullable', 'integer', 'min:1'],
        ]);

        $payments = SettingsService::payments();

        $result = (new CatalogQuery($request->all()))
            ->forCollection($collection)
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
            'collection' => [
                'id' => $collection->id,
                'name' => $collection->name,
                'slug' => $collection->slug,
                'description' => $collection->description ?? null,
            ],
            'hideCollectionFilter' => true,
            'breadcrumbs' => [
                ['label' => 'Início', 'slug' => '/'],
                ['label' => $collection->name, 'slug' => null],
            ],
        ]);
    }
}

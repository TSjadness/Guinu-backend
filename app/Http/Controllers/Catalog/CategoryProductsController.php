<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\Catalog\CatalogQuery;
use App\Services\Catalog\ProductSummaryBuilder;
use App\Services\Catalog\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryProductsController extends Controller
{
    /** Listar produtos de uma categoria. */
    public function __invoke(string $slug, Request $request): JsonResponse
    {
        $category = Category::active()->where('slug', $slug)->firstOrFail();

        $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'tamanho' => ['nullable', 'string'],
            'cor' => ['nullable', 'string', 'max:40'],
            'colecao' => ['nullable', 'string', 'max:80'],
            'preco' => ['nullable', 'string', 'regex:/^\d+(-\d+)?$/'],
            'estoque' => ['nullable', 'in:0,1'],
            'ordem' => ['nullable', 'in:relevancia,lancamentos,mais-vendidos,menor-preco,maior-preco'],
            'pagina' => ['nullable', 'integer', 'min:1'],
        ]);

        $payments = SettingsService::payments();

        // Virtual category rules
        $params = $request->all();
        $result = (new CatalogQuery($params))
            ->forCategory($category)
            ->applyFilters()
            ->applyOrder()
            ->paginate();

        $items = ProductSummaryBuilder::buildMany($result['items'], $payments);

        $subcategories = $category->children()
            ->active()
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug])
            ->all();

        return response()->json([
            'data' => $items,
            'meta' => [
                'page' => $result['page'],
                'perPage' => $result['perPage'],
                'total' => $result['total'],
                'pageCount' => $result['pageCount'],
            ],
            'facets' => $result['facets'],
            'category' => [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'image' => $category->image,
                'bannerImage' => $category->banner_image,
                'rule' => $category->rule,
                'seo' => [
                    'title' => $category->seo_title,
                    'description' => $category->seo_description,
                ],
            ],
            'subcategories' => $subcategories,
            'breadcrumbs' => [
                ['label' => 'Início', 'slug' => '/'],
                ['label' => 'Produtos', 'slug' => '/produtos'],
                ['label' => $category->name, 'slug' => null],
            ],
        ]);
    }
}

<?php

namespace App\Services\Catalog;

use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection as LaravelCollection;

class CatalogQuery
{
    private Builder $query;

    private array $params;

    private ?string $categoryScope = null;

    private ?string $collectionScope = null;

    public function __construct(array $params = [])
    {
        $this->params = $params;
        $this->query = Product::visible()
            ->whereHas('category', fn ($q) => $q->active());
    }

    public function forCategory(Category $category): static
    {
        $this->categoryScope = $category->id;
        $ids = [$category->id];
        // Include children
        $ids = array_merge($ids, $category->children()->pluck('id')->all());
        $this->query->whereIn('category_id', $ids);

        return $this;
    }

    public function forCollection(Collection $collection): static
    {
        $this->collectionScope = $collection->id;
        $this->query->whereHas('collections', fn ($q) => $q->where('collections.id', $collection->id));

        return $this;
    }

    public function applyFilters(): static
    {
        $p = $this->params;

        // Text search
        if (! empty($p['q'])) {
            $term = '%'.$this->normalizeSearch($p['q']).'%';
            $this->query->where(function (Builder $q) use ($term): void {
                $q->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(short_description) LIKE ?', [$term]);
            });
        }

        // Size filter
        if (! empty($p['tamanho'])) {
            $sizes = array_slice(explode(',', $p['tamanho']), 0, 20);
            $this->query->whereHas('variants', fn ($q) => $q->whereIn('size', $sizes)->where('active', true));
        }

        // Color filter
        if (! empty($p['cor'])) {
            $this->query->whereHas('colors', fn ($q) => $q->where('code', $p['cor']));
        }

        // Collection filter
        if (! empty($p['colecao'])) {
            $this->query->whereHas('collections', fn ($q) => $q->where('slug', $p['colecao'])->where('status', 'active'));
        }

        // Price filter (in reais, convert to cents)
        if (! empty($p['preco'])) {
            [$minR, $maxR] = array_pad(explode('-', $p['preco']), 2, null);
            if ($minR !== null) {
                $this->query->where('price_cents', '>=', (int) $minR * 100);
            }
            if ($maxR !== null) {
                $this->query->where('price_cents', '<=', (int) $maxR * 100);
            }
        }

        // In stock filter
        if (! empty($p['estoque'])) {
            $this->query->whereHas('variants', function (Builder $q): void {
                $q->where('active', true)->whereHas('inventoryItem', function (Builder $inv): void {
                    $inv->whereRaw('on_hand - reserved > 0');
                });
            });
        }

        // IDs filter (for favorites)
        if (! empty($p['ids'])) {
            $ids = explode(',', $p['ids']);
            $this->query->whereIn('id', $ids);
        }

        return $this;
    }

    public function applyOrder(): static
    {
        $ordem = $this->params['ordem'] ?? 'relevancia';

        match ($ordem) {
            'lancamentos' => $this->query->orderBy('is_new', 'desc')->orderBy('published_at', 'desc'),
            'mais-vendidos' => $this->query->orderBy('sold_count', 'desc'),
            'menor-preco' => $this->query->orderBy('price_cents', 'asc'),
            'maior-preco' => $this->query->orderBy('price_cents', 'desc'),
            default => $this->query->orderBy('featured', 'desc')->orderBy('published_at', 'desc'),
        };

        return $this;
    }

    /**
     * @return array{items:LaravelCollection,total:int,page:int,perPage:int,pageCount:int,facets:array}
     */
    public function paginate(): array
    {
        $page = max(1, (int) ($this->params['pagina'] ?? 1));
        $perPage = max(1, min(50, (int) ($this->params['por_pagina'] ?? 12)));

        $total = (clone $this->query)->count();
        $pageCount = (int) ceil($total / $perPage);

        $productIds = (clone $this->query)
            ->select('products.id')
            ->skip(($page - 1) * $perPage)
            ->take($perPage)
            ->pluck('id');

        $products = Product::with(['colors', 'images', 'variants.inventoryItem', 'category'])
            ->whereIn('id', $productIds)
            ->get()
            ->sortBy(fn ($p) => $productIds->search($p->id))
            ->values();

        $facets = $this->buildFacets();

        return [
            'items' => $products,
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'pageCount' => $pageCount,
            'facets' => $facets,
        ];
    }

    private function buildFacets(): array
    {
        // Use the base query without pagination to compute facets
        $baseQuery = clone $this->query;

        $productIds = $baseQuery->select('products.id')->pluck('id');

        // Sizes
        $sizes = \DB::table('product_variants')
            ->whereIn('product_id', $productIds)
            ->where('active', true)
            ->select('size', \DB::raw('COUNT(DISTINCT product_id) as count'))
            ->groupBy('size')
            ->orderBy('size')
            ->get()
            ->map(fn ($r) => ['value' => $r->size, 'label' => $r->size, 'count' => (int) $r->count])
            ->values()
            ->all();

        // Colors
        $colors = \DB::table('product_colors')
            ->whereIn('product_id', $productIds)
            ->select('code', 'name', 'hex', \DB::raw('COUNT(DISTINCT product_id) as count'))
            ->groupBy('code', 'name', 'hex')
            ->get()
            ->map(fn ($r) => ['value' => $r->code, 'label' => $r->name, 'hex' => $r->hex, 'count' => (int) $r->count])
            ->values()
            ->all();

        // Collections
        $collections = \DB::table('collection_product')
            ->join('collections', 'collections.id', '=', 'collection_product.collection_id')
            ->whereIn('collection_product.product_id', $productIds)
            ->where('collections.status', 'active')
            ->select('collections.slug as value', 'collections.name as label', \DB::raw('COUNT(DISTINCT collection_product.product_id) as count'))
            ->groupBy('collections.id', 'collections.slug', 'collections.name')
            ->get()
            ->map(fn ($r) => ['value' => $r->value, 'label' => $r->label, 'count' => (int) $r->count])
            ->values()
            ->all();

        // Price range
        $priceRange = \DB::table('products')
            ->whereIn('id', $productIds)
            ->selectRaw('MIN(price_cents) as min, MAX(price_cents) as max')
            ->first();

        return [
            'sizes' => $sizes,
            'colors' => $colors,
            'collections' => $collections,
            'price' => [
                'min' => (int) ($priceRange->min ?? 0),
                'max' => (int) ($priceRange->max ?? 0),
            ],
        ];
    }

    public function suggest(string $q, int $limit = 5): array
    {
        $term = '%'.$this->normalizeSearch($q).'%';

        return Product::visible()
            ->whereHas('category', fn ($qu) => $qu->active())
            ->whereRaw('LOWER(name) LIKE ?', [$term])
            ->orderBy('featured', 'desc')
            ->orderBy('sold_count', 'desc')
            ->limit($limit)
            ->pluck('name')
            ->all();
    }

    private function normalizeSearch(string $q): string
    {
        // Remove accents (best effort), lowercase
        $q = mb_strtolower(trim($q));
        $q = strtr($q, [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'õ' => 'o', 'ô' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u',
            'ç' => 'c', 'ñ' => 'n',
        ]);

        return $q;
    }
}

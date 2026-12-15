<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Catalog\AdminProductService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    /** Listar produtos com filtros. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Products, PermissionAction::View);

        $paginator = AdminProductService::listProducts($request->query());

        return response()->json([
            'data' => $paginator->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'skuBase' => $p->sku_base,
                'image' => $p->images->sortBy('sort_order')->first()?->src,
                'status' => $p->status?->value,
                'channel' => $p->channel?->value,
                'priceCents' => $p->price_cents,
                'promoPriceCents' => self::activePromoPriceCents($p),
                'colors' => $p->colors->map(fn ($c) => ['code' => $c->code, 'name' => $c->name, 'hex' => $c->hex])->values()->all(),
                'variantsCount' => $p->variants->where('active', true)->count(),
                'onHand' => self::sumStock($p, 'on_hand'),
                'available' => self::sumStock($p, 'available'),
                'stockState' => self::aggregateStock($p),
                'featured' => $p->featured,
                'hasSales' => $p->has_sales,
                'soldCount' => $p->sold_count,
                'categoryId' => $p->category_id,
                'categoryName' => $p->category?->name,
                'updatedAt' => $p->updated_at?->toISOString(),
            ])->values()->all(),
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /** Exibir detalhes completos de um produto. */
    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Products, PermissionAction::View);

        $product = AdminProductService::getProduct($id);

        return response()->json(['data' => AdminProductService::formatProductAdmin($product)]);
    }

    /** Criar produto com cores, variantes e imagens. */
    public function store(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Products, PermissionAction::Create);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'shortDescription' => ['nullable', 'max:200'],
            'description' => ['nullable', 'max:5000'],
            'skuBase' => ['required', 'regex:/^[A-Z0-9-]{3,24}$/', 'unique:products,sku_base'],
            'brand' => ['nullable', 'max:60'],
            'categoryId' => ['required', 'exists:categories,id'],
            'collectionIds' => ['nullable', 'array'],
            'collectionIds.*' => ['exists:collections,id'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:30'],
            'status' => ['required', 'in:draft,active,inactive'],
            'featured' => ['boolean'],
            'isNew' => ['boolean'],
            'channel' => ['required', 'in:retail,wholesale,both'],
            'costCents' => ['required', 'integer', 'min:0'],
            'priceCents' => ['required', 'integer', 'min:1'],
            'promotion' => ['nullable', 'array'],
            'promotion.priceCents' => ['nullable', 'integer', 'min:0', 'lt:priceCents'],
            'promotion.startsAt' => ['nullable', 'date'],
            'promotion.endsAt' => ['nullable', 'date', 'after:promotion.startsAt'],
            'wholesalePriceCents' => ['nullable', 'integer', 'min:1'],
            'colors' => ['required', 'array', 'min:1', 'max:20'],
            'colors.*.name' => ['required', 'max:40'],
            'colors.*.hex' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'sizes' => ['nullable', 'array', 'max:12'],
            'variants' => ['nullable', 'array'],
            'variants.*.colorCode' => ['required', 'string'],
            'variants.*.size' => ['required', 'string', 'max:6'],
            'variants.*.minStock' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'variants.*.active' => ['nullable', 'boolean'],
            'variants.*.priceCents' => ['nullable', 'integer', 'min:1'],
            'variants.*.initialStock' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'images' => ['nullable', 'array', 'max:40'],
            'images.*.src' => ['required', 'string'],
            'images.*.alt' => ['required', 'max:160'],
            'images.*.colorCode' => ['nullable', 'string'],
            'specs' => ['nullable', 'array'],
            'specs.weightGsm' => ['nullable', 'integer', 'min:1', 'max:2000'],
            'sizeTableId' => ['nullable', 'exists:size_tables,id'],
            'shipping' => ['required', 'array'],
            'shipping.weightGrams' => ['required', 'integer', 'min:1', 'max:30000'],
            'shipping.lengthCm' => ['required', 'integer', 'min:1', 'max:200'],
            'shipping.widthCm' => ['required', 'integer', 'min:1', 'max:200'],
            'shipping.heightCm' => ['required', 'integer', 'min:1', 'max:200'],
            'fiscal' => ['nullable', 'array'],
            'fiscal.ncm' => ['nullable', 'regex:/^\d{4}\.\d{2}\.\d{2}$/'],
            'fiscal.cfop' => ['nullable', 'regex:/^\d{4}$/'],
            'fiscal.origin' => ['nullable', 'regex:/^[0-8]$/'],
            'fiscal.unit' => ['nullable', 'max:6'],
            'seo' => ['nullable', 'array'],
            'seo.title' => ['nullable', 'max:70'],
            'seo.description' => ['nullable', 'max:160'],
        ]);

        $product = AdminProductService::createProduct($data, $request->user());

        return response()->json(['data' => AdminProductService::formatProductAdmin($product)], 201);
    }

    /** Atualizar produto. */
    public function update(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Products, PermissionAction::Edit);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'slug' => ['nullable', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'shortDescription' => ['nullable', 'max:200'],
            'description' => ['nullable', 'max:5000'],
            'skuBase' => ['sometimes', 'required', 'regex:/^[A-Z0-9-]{3,24}$/', "unique:products,sku_base,{$id}"],
            'brand' => ['nullable', 'max:60'],
            'categoryId' => ['sometimes', 'required', 'exists:categories,id'],
            'collectionIds' => ['nullable', 'array'],
            'collectionIds.*' => ['exists:collections,id'],
            'tags' => ['nullable', 'array', 'max:20'],
            'tags.*' => ['string', 'max:30'],
            'status' => ['sometimes', 'required', 'in:draft,active,inactive'],
            'featured' => ['boolean'],
            'isNew' => ['boolean'],
            'channel' => ['sometimes', 'required', 'in:retail,wholesale,both'],
            'costCents' => ['integer', 'min:0'],
            'priceCents' => ['integer', 'min:1'],
            'promotion' => ['nullable', 'array'],
            'promotion.priceCents' => ['nullable', 'integer', 'min:0'],
            'promotion.startsAt' => ['nullable', 'date'],
            'promotion.endsAt' => ['nullable', 'date'],
            'wholesalePriceCents' => ['nullable', 'integer', 'min:1'],
            'colors' => ['nullable', 'array', 'min:1', 'max:20'],
            'colors.*.name' => ['required_with:colors', 'max:40'],
            'colors.*.hex' => ['required_with:colors', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'variants' => ['nullable', 'array'],
            'variants.*.colorCode' => ['required', 'string'],
            'variants.*.size' => ['required', 'string', 'max:6'],
            'variants.*.minStock' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'variants.*.active' => ['nullable', 'boolean'],
            'variants.*.priceCents' => ['nullable', 'integer', 'min:1'],
            'variants.*.initialStock' => ['nullable', 'integer', 'min:0', 'max:99999'],
            'images' => ['nullable', 'array', 'max:40'],
            'images.*.id' => ['nullable', 'string'],
            'images.*.src' => ['required_without:images.*.id', 'string'],
            'images.*.alt' => ['required', 'max:160'],
            'images.*.colorCode' => ['nullable', 'string'],
            'specs' => ['nullable', 'array'],
            'sizeTableId' => ['nullable', 'exists:size_tables,id'],
            'shipping' => ['nullable', 'array'],
            'shipping.weightGrams' => ['integer', 'min:1', 'max:30000'],
            'shipping.lengthCm' => ['integer', 'min:1', 'max:200'],
            'shipping.widthCm' => ['integer', 'min:1', 'max:200'],
            'shipping.heightCm' => ['integer', 'min:1', 'max:200'],
            'fiscal' => ['nullable', 'array'],
            'seo' => ['nullable', 'array'],
            'seo.title' => ['nullable', 'max:70'],
            'seo.description' => ['nullable', 'max:160'],
        ]);

        $product = AdminProductService::updateProduct($id, $data, $request->user());

        return response()->json(['data' => AdminProductService::formatProductAdmin($product)]);
    }

    /** Alterar status do produto. */
    public function setStatus(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Products, PermissionAction::Edit);

        $request->validate(['status' => ['required', 'string', 'in:draft,active,inactive']]);

        $product = AdminProductService::setProductStatus($id, $request->input('status'), $request->user());

        return response()->json(['data' => ['id' => $product->id, 'status' => $product->status?->value]]);
    }

    /** Duplicar produto como rascunho. */
    public function duplicate(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Products, PermissionAction::Create);

        $product = AdminProductService::duplicateProduct($id, $request->user());

        return response()->json(['data' => AdminProductService::formatProductAdmin($product)], 201);
    }

    /** Excluir produto. */
    public function destroy(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Products, PermissionAction::Delete);

        AdminProductService::deleteProduct($id, $request->user());

        return response()->json(null, 204);
    }

    /** Soma de estoque (on_hand ou disponível) das variações ativas. */
    private static function sumStock(Product $p, string $field): int
    {
        return (int) ($p->variants ?? collect())
            ->where('active', true)
            ->sum(fn ($v) => $field === 'available'
                ? max(0, ($v->inventoryItem?->on_hand ?? 0) - ($v->inventoryItem?->reserved ?? 0))
                : ($v->inventoryItem?->on_hand ?? 0));
    }

    /** Preço promocional vigente (null se não houver promoção ativa agora). */
    private static function activePromoPriceCents(Product $p): ?int
    {
        if ($p->promotion_price_cents === null) {
            return null;
        }
        $now = now();
        if ($p->promotion_starts_at !== null && $now->lt($p->promotion_starts_at)) {
            return null;
        }
        if ($p->promotion_ends_at !== null && $now->gt($p->promotion_ends_at)) {
            return null;
        }

        return (int) $p->promotion_price_cents;
    }

    private static function aggregateStock(Product $p): string
    {
        $variants = ($p->variants ?? collect())->where('active', true);

        if ($variants->isEmpty()) {
            return 'out';
        }

        $totalAvailable = $variants->sum(fn ($v) => max(0, ($v->inventoryItem?->on_hand ?? 0) - ($v->inventoryItem?->reserved ?? 0)));
        $totalMinStock = $variants->sum(fn ($v) => $v->inventoryItem?->min_stock ?? 0);

        if ($totalAvailable <= 0) {
            return 'out';
        }

        if ($totalAvailable <= $totalMinStock) {
            return 'low';
        }

        return 'ok';
    }
}

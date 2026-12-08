<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\SlugRedirect;
use App\Services\Catalog\PricingService;
use App\Services\Catalog\SettingsService;
use Illuminate\Http\JsonResponse;

class ProductShowController extends Controller
{
    /** Exibir detalhes de um produto pelo slug. */
    public function __invoke(string $slug): JsonResponse
    {
        $product = Product::visible()
            ->with([
                'colors',
                'images',
                'variants.inventoryItem',
                'category',
                'collections',
                'sizeTable',
                'reviews' => fn ($q) => $q->where('status', ReviewStatus::Approved)->latest(),
            ])
            ->where('slug', $slug)
            ->first();

        if ($product === null) {
            // Check slug redirect
            $redirect = SlugRedirect::where('old_slug', $slug)->where('entity', 'product')->first();
            if ($redirect) {
                $target = Product::visible()->where('id', $redirect->target_id)->first();
                if ($target) {
                    return response()->json([
                        'redirect' => ['slug' => $target->slug, 'permanent' => true],
                    ], 301);
                }
            }

            abort(404, 'Produto não encontrado.');
        }

        $payments = SettingsService::payments();

        // Build variants with effective pricing and stock
        $variants = $product->variants
            ->where('active', true)
            ->map(function ($variant) use ($product): array {
                $inv = $variant->inventoryItem;
                $available = $inv ? max(0, $inv->on_hand - $inv->reserved) : 0;
                $pricing = PricingService::effectivePrice(
                    $product->price_cents,
                    $variant->price_cents,
                    $product->promotion_price_cents,
                    $product->promotion_starts_at,
                    $product->promotion_ends_at,
                );

                return [
                    'id' => $variant->id,
                    'sku' => $variant->sku,
                    'colorCode' => $variant->color_code,
                    'size' => $variant->size,
                    'minStock' => $variant->min_stock,
                    'active' => $variant->active,
                    'available' => $available,
                ];
            })
            ->values()
            ->all();

        // Stock map
        $stock = collect($variants)->mapWithKeys(fn ($v) => [$v['id'] => $v['available']])->all();

        // Prices map (per variant)
        $prices = $product->variants
            ->where('active', true)
            ->mapWithKeys(function ($variant) use ($product): array {
                $pricing = PricingService::effectivePrice(
                    $product->price_cents,
                    $variant->price_cents,
                    $product->promotion_price_cents,
                    $product->promotion_starts_at,
                    $product->promotion_ends_at,
                );

                return [$variant->id => [
                    'priceCents' => $pricing['priceCents'],
                    'compareAtCents' => $pricing['compareAtCents'],
                    'onSale' => $pricing['onSale'],
                ]];
            })
            ->all();

        // Base price from product
        $basePrice = PricingService::effectivePrice(
            $product->price_cents,
            null,
            $product->promotion_price_cents,
            $product->promotion_starts_at,
            $product->promotion_ends_at,
        );

        $pixDiscountPercent = (float) ($payments['pixDiscountPercent'] ?? 5);
        $pixPriceCents = PricingService::pixPrice($basePrice['priceCents'], $pixDiscountPercent);
        $installments = PricingService::installments($basePrice['priceCents'], $payments);

        // Reviews
        $reviews = $product->reviews->map(fn ($r) => [
            'id' => $r->id,
            'rating' => $r->rating,
            'title' => $r->title,
            'body' => $r->body,
            'authorName' => $r->author_name,
            'createdAt' => $r->created_at->toISOString(),
            'reply' => $r->reply_body,
        ])->all();

        $reviewCount = $product->reviews->count();
        $reviewAverage = $reviewCount > 0
            ? round($product->reviews->avg('rating'), 1)
            : 0;

        // Product data (strip admin-only fields)
        $productData = [
            'id' => $product->id,
            'name' => $product->name,
            'slug' => $product->slug,
            'shortDescription' => $product->short_description,
            'description' => $product->description,
            'skuBase' => $product->sku_base,
            'brand' => $product->brand,
            'categoryId' => $product->category_id,
            'collectionIds' => $product->collections->pluck('id')->all(),
            'status' => $product->status->value,
            'featured' => $product->featured,
            'isNew' => $product->is_new,
            'channel' => $product->channel->value,
            'priceCents' => $product->price_cents,
            'colors' => $product->colors->map(fn ($c) => [
                'code' => $c->code,
                'name' => $c->name,
                'hex' => $c->hex,
            ])->all(),
            'sizes' => $product->variants->where('active', true)->pluck('size')->unique()->values()->all(),
            'variants' => $variants,
            'images' => $product->images->map(fn ($img) => [
                'id' => $img->id,
                'src' => $img->src,
                'alt' => $img->alt,
                'colorCode' => $img->color_code,
                'sortOrder' => $img->sort_order,
            ])->all(),
            'specs' => $product->specs,
            'sizeTableId' => $product->size_table_id,
            'shipping' => [
                'weightGrams' => $product->weight_grams,
                'lengthCm' => $product->length_cm,
                'widthCm' => $product->width_cm,
                'heightCm' => $product->height_cm,
            ],
            'seo' => [
                'title' => $product->seo_title,
                'description' => $product->seo_description,
                'ogImage' => $product->seo_og_image,
            ],
        ];

        return response()->json(['data' => [
            'product' => $productData,
            'category' => $product->category ? [
                'name' => $product->category->name,
                'slug' => $product->category->slug,
            ] : null,
            'collections' => $product->collections->map(fn ($c) => [
                'name' => $c->name,
                'slug' => $c->slug,
            ])->all(),
            'sizeTable' => $product->sizeTable ? [
                'id' => $product->sizeTable->id,
                'name' => $product->sizeTable->name ?? null,
                'garmentType' => $product->sizeTable->garment_type->value,
                'columns' => $product->sizeTable->columns,
                'rows' => $product->sizeTable->rows,
                'howToMeasure' => $product->sizeTable->how_to_measure,
                'fitRule' => $product->sizeTable->fit_rule,
            ] : null,
            'stock' => $stock,
            'prices' => $prices,
            'basePrice' => $basePrice,
            'pixPriceCents' => $pixPriceCents,
            'installments' => $installments,
            'reviews' => $reviews,
            'reviewSummary' => [
                'average' => $reviewAverage,
                'count' => $reviewCount,
            ],
            'related' => [],
            'completeTheLook' => [],
            'breadcrumbs' => $this->buildBreadcrumbs($product),
        ]]);
    }

    private function buildBreadcrumbs(Product $product): array
    {
        $crumbs = [
            ['label' => 'Início', 'slug' => '/'],
            ['label' => 'Produtos', 'slug' => '/produtos'],
        ];

        if ($product->category) {
            $crumbs[] = [
                'label' => $product->category->name,
                'slug' => '/categorias/'.$product->category->slug,
            ];
        }

        $crumbs[] = ['label' => $product->name, 'slug' => null];

        return $crumbs;
    }
}

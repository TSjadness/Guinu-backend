<?php

namespace App\Services\Catalog;

use App\Enums\ProductStatus;
use App\Enums\StockMovementType;
use App\Exceptions\DomainException;
use App\Models\Category;
use App\Models\Collection;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\ProductColor;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\SizeTable;
use App\Models\SlugRedirect;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Media\UploadService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminProductService
{
    public static function listProducts(array $params): LengthAwarePaginator
    {
        $q = Product::with(['category:id,name', 'variants.inventoryItem'])
            ->withTrashed(false);

        if (! empty($params['q'])) {
            $term = '%'.mb_strtolower(trim($params['q'])).'%';
            $q->where(function ($query) use ($term): void {
                $query->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(sku_base) LIKE ?', [$term]);
            });
        }

        if (! empty($params['status'])) {
            $q->where('status', $params['status']);
        }

        if (! empty($params['categoryId'])) {
            $q->where('category_id', $params['categoryId']);
        }

        if (! empty($params['stock'])) {
            $q->whereHas('variants', function ($vq) use ($params): void {
                $vq->where('active', true)->whereHas('inventoryItem', function ($iq) use ($params): void {
                    $available = DB::raw('on_hand - reserved');
                    match ($params['stock']) {
                        'out' => $iq->whereRaw('on_hand - reserved <= 0'),
                        'low' => $iq->whereRaw('on_hand - reserved > 0')->whereRaw('on_hand - reserved <= min_stock'),
                        'ok' => $iq->whereRaw('on_hand - reserved > min_stock'),
                        default => null,
                    };
                });
            });
        }

        $perPage = min(50, max(1, (int) ($params['perPage'] ?? 20)));

        return $q->orderBy('name')->paginate($perPage);
    }

    public static function getProduct(string $id): Product
    {
        return Product::with([
            'category:id,name',
            'colors',
            'variants.inventoryItem',
            'images',
            'collections:id,name',
            'sizeTable:id,name',
        ])->findOrFail($id);
    }

    public static function createProduct(array $data, User $actor): Product
    {
        return DB::transaction(function () use ($data, $actor): Product {
            $slug = self::generateSlug($data['slug'] ?? '', $data['name'], null);

            $product = Product::create([
                'name' => $data['name'],
                'slug' => $slug,
                'short_description' => $data['shortDescription'] ?? '',
                'description' => $data['description'] ?? null,
                'sku_base' => $data['skuBase'],
                'brand' => $data['brand'] ?? 'GUINU',
                'category_id' => $data['categoryId'],
                'status' => $data['status'] ?? ProductStatus::Draft->value,
                'featured' => $data['featured'] ?? false,
                'is_new' => $data['isNew'] ?? false,
                'channel' => $data['channel'] ?? 'retail',
                'cost_cents' => $data['costCents'] ?? 0,
                'price_cents' => $data['priceCents'],
                'promotion_price_cents' => $data['promotion']['priceCents'] ?? null,
                'promotion_starts_at' => $data['promotion']['startsAt'] ?? null,
                'promotion_ends_at' => $data['promotion']['endsAt'] ?? null,
                'wholesale_price_cents' => $data['wholesalePriceCents'] ?? null,
                'specs' => $data['specs'] ?? null,
                'size_table_id' => $data['sizeTableId'] ?? null,
                'weight_grams' => $data['shipping']['weightGrams'] ?? 250,
                'length_cm' => $data['shipping']['lengthCm'] ?? 20,
                'width_cm' => $data['shipping']['widthCm'] ?? 20,
                'height_cm' => $data['shipping']['heightCm'] ?? 5,
                'fiscal' => $data['fiscal'] ?? null,
                'seo_title' => $data['seo']['title'] ?? null,
                'seo_description' => $data['seo']['description'] ?? null,
                'published_at' => ($data['status'] ?? '') === ProductStatus::Active->value ? now() : null,
            ]);

            // Tags
            if (! empty($data['tags'])) {
                self::syncTags($product->id, $data['tags']);
            }

            // Colors
            $colorMap = [];
            foreach ($data['colors'] ?? [] as $colorData) {
                $code = $colorData['code'] ?? Str::slug($colorData['name']);
                $color = ProductColor::create([
                    'product_id' => $product->id,
                    'code' => $code,
                    'name' => $colorData['name'],
                    'hex' => $colorData['hex'],
                ]);
                $colorMap[$code] = $color;
            }

            // Variants + Inventory
            foreach ($data['variants'] ?? [] as $variantData) {
                self::createVariantWithInventory($product, $variantData, $data['skuBase']);
            }

            // Images
            foreach ($data['images'] ?? [] as $i => $imageData) {
                $src = self::resolveImageSrc($imageData['src']);
                ProductImage::create([
                    'product_id' => $product->id,
                    'src' => $src,
                    'alt' => $imageData['alt'],
                    'color_code' => $imageData['colorCode'] ?? null,
                    'sort_order' => $i,
                ]);
            }

            // Collections
            if (! empty($data['collectionIds'])) {
                $product->collections()->sync($data['collectionIds']);
            }

            AuditService::record('product', $product->id, 'created', null, ['name' => $product->name, 'skuBase' => $product->sku_base], $actor->id);

            return self::getProduct($product->id);
        });
    }

    public static function updateProduct(string $id, array $data, User $actor): Product
    {
        return DB::transaction(function () use ($id, $data, $actor): Product {
            $product = Product::findOrFail($id);

            $newSlug = self::generateSlug($data['slug'] ?? '', $data['name'] ?? $product->name, $id);

            if ($newSlug !== $product->slug) {
                self::saveSlugRedirect('product', $product->slug, $newSlug);
            }

            $before = ['name' => $product->name, 'slug' => $product->slug, 'status' => $product->status?->value];

            $newStatus = $data['status'] ?? $product->status?->value;
            $publishedAt = $product->published_at;
            if ($newStatus === ProductStatus::Active->value && $publishedAt === null) {
                $publishedAt = now();
            }

            $product->update([
                'name' => $data['name'] ?? $product->name,
                'slug' => $newSlug,
                'short_description' => $data['shortDescription'] ?? $product->short_description,
                'description' => array_key_exists('description', $data) ? $data['description'] : $product->description,
                'sku_base' => $data['skuBase'] ?? $product->sku_base,
                'brand' => $data['brand'] ?? $product->brand,
                'category_id' => $data['categoryId'] ?? $product->category_id,
                'status' => $newStatus,
                'featured' => $data['featured'] ?? $product->featured,
                'is_new' => $data['isNew'] ?? $product->is_new,
                'channel' => $data['channel'] ?? $product->channel?->value,
                'cost_cents' => $data['costCents'] ?? $product->cost_cents,
                'price_cents' => $data['priceCents'] ?? $product->price_cents,
                'promotion_price_cents' => array_key_exists('promotion', $data) ? ($data['promotion']['priceCents'] ?? null) : $product->promotion_price_cents,
                'promotion_starts_at' => array_key_exists('promotion', $data) ? ($data['promotion']['startsAt'] ?? null) : $product->promotion_starts_at,
                'promotion_ends_at' => array_key_exists('promotion', $data) ? ($data['promotion']['endsAt'] ?? null) : $product->promotion_ends_at,
                'wholesale_price_cents' => array_key_exists('wholesalePriceCents', $data) ? $data['wholesalePriceCents'] : $product->wholesale_price_cents,
                'specs' => array_key_exists('specs', $data) ? $data['specs'] : $product->specs,
                'size_table_id' => array_key_exists('sizeTableId', $data) ? $data['sizeTableId'] : $product->size_table_id,
                'weight_grams' => $data['shipping']['weightGrams'] ?? $product->weight_grams,
                'length_cm' => $data['shipping']['lengthCm'] ?? $product->length_cm,
                'width_cm' => $data['shipping']['widthCm'] ?? $product->width_cm,
                'height_cm' => $data['shipping']['heightCm'] ?? $product->height_cm,
                'fiscal' => array_key_exists('fiscal', $data) ? $data['fiscal'] : $product->fiscal,
                'seo_title' => $data['seo']['title'] ?? $product->seo_title,
                'seo_description' => $data['seo']['description'] ?? $product->seo_description,
                'published_at' => $publishedAt,
            ]);

            // Tags
            if (array_key_exists('tags', $data)) {
                self::syncTags($product->id, $data['tags'] ?? []);
            }

            // Colors: upsert by code
            if (array_key_exists('colors', $data)) {
                $existingCodes = ProductColor::where('product_id', $id)->pluck('code')->all();
                $newCodes = [];

                foreach ($data['colors'] as $colorData) {
                    $code = $colorData['code'] ?? Str::slug($colorData['name']);
                    $newCodes[] = $code;

                    ProductColor::updateOrCreate(
                        ['product_id' => $id, 'code' => $code],
                        ['name' => $colorData['name'], 'hex' => $colorData['hex']],
                    );
                }

                $removedCodes = array_diff($existingCodes, $newCodes);
                if (! empty($removedCodes)) {
                    ProductColor::where('product_id', $id)->whereIn('code', $removedCodes)->delete();
                }
            }

            // Variants: create new ones, update existing
            if (array_key_exists('variants', $data)) {
                $skuBase = $data['skuBase'] ?? $product->sku_base;

                foreach ($data['variants'] as $variantData) {
                    $existing = ProductVariant::where('product_id', $id)
                        ->where('color_code', $variantData['colorCode'])
                        ->where('size', $variantData['size'])
                        ->first();

                    if ($existing) {
                        $existing->update([
                            'min_stock' => $variantData['minStock'] ?? $existing->min_stock,
                            'active' => $variantData['active'] ?? $existing->active,
                            'price_cents' => $variantData['priceCents'] ?? $existing->price_cents,
                        ]);
                        // Update min_stock in inventory too
                        InventoryItem::where('variant_id', $existing->id)
                            ->update(['min_stock' => $variantData['minStock'] ?? $existing->min_stock]);
                    } else {
                        // New variant
                        $variantData['colorCode'] = $variantData['colorCode'];
                        $variantData['size'] = $variantData['size'];
                        self::createVariantWithInventory($product, $variantData, $skuBase);
                    }
                }
            }

            // Images: replace all
            if (array_key_exists('images', $data)) {
                // Keep images with known IDs, delete the rest
                $keepIds = collect($data['images'])->filter(fn ($img) => ! empty($img['id']))->pluck('id')->all();
                ProductImage::where('product_id', $id)->whereNotIn('id', $keepIds)->delete();

                foreach ($data['images'] as $i => $imageData) {
                    if (! empty($imageData['id'])) {
                        ProductImage::where('id', $imageData['id'])->update([
                            'alt' => $imageData['alt'],
                            'color_code' => $imageData['colorCode'] ?? null,
                            'sort_order' => $i,
                        ]);
                    } else {
                        $src = self::resolveImageSrc($imageData['src']);
                        ProductImage::create([
                            'product_id' => $id,
                            'src' => $src,
                            'alt' => $imageData['alt'],
                            'color_code' => $imageData['colorCode'] ?? null,
                            'sort_order' => $i,
                        ]);
                    }
                }
            }

            // Collections
            if (array_key_exists('collectionIds', $data)) {
                $product->collections()->sync($data['collectionIds'] ?? []);
            }

            AuditService::record('product', $id, 'updated', $before, ['name' => $product->name, 'slug' => $newSlug], $actor->id);

            return self::getProduct($id);
        });
    }

    public static function setProductStatus(string $id, string $status, User $actor): Product
    {
        $product = Product::findOrFail($id);

        try {
            $statusEnum = ProductStatus::from($status);
        } catch (\ValueError) {
            throw DomainException::validation('Status inválido.');
        }

        $before = ['status' => $product->status?->value];
        $product->status = $statusEnum;

        if ($statusEnum === ProductStatus::Active && $product->published_at === null) {
            $product->published_at = now();
        }

        $product->save();

        AuditService::record('product', $id, 'status_changed', $before, ['status' => $status], $actor->id);

        return $product;
    }

    public static function duplicateProduct(string $id, User $actor): Product
    {
        return DB::transaction(function () use ($id, $actor): Product {
            $original = Product::with(['colors', 'variants.inventoryItem', 'images', 'collections'])->findOrFail($id);

            $newSkuBase = self::generateUniqueSkuBase($original->sku_base);
            $newSlug = self::generateSlug('', $original->name.' cópia', null);

            $copy = $original->replicate(['sold_count', 'has_sales', 'published_at', 'deleted_at']);
            $copy->slug = $newSlug;
            $copy->sku_base = $newSkuBase;
            $copy->status = ProductStatus::Draft;
            $copy->sold_count = 0;
            $copy->has_sales = false;
            $copy->published_at = null;
            $copy->save();

            // Copy colors
            foreach ($original->colors as $color) {
                ProductColor::create([
                    'product_id' => $copy->id,
                    'code' => $color->code,
                    'name' => $color->name,
                    'hex' => $color->hex,
                ]);
            }

            // Copy variants (without stock, no initial inventory)
            foreach ($original->variants as $variant) {
                $newSku = self::buildVariantSku($newSkuBase, $variant->color_code, $variant->size);

                $newVariant = ProductVariant::create([
                    'product_id' => $copy->id,
                    'sku' => $newSku,
                    'color_code' => $variant->color_code,
                    'size' => $variant->size,
                    'price_cents' => $variant->price_cents,
                    'wholesale_price_cents' => $variant->wholesale_price_cents,
                    'min_stock' => $variant->min_stock,
                    'active' => false, // duplicate starts inactive
                ]);

                InventoryItem::create([
                    'product_id' => $copy->id,
                    'variant_id' => $newVariant->id,
                    'sku' => $newSku,
                    'on_hand' => 0,
                    'reserved' => 0,
                    'min_stock' => $variant->min_stock,
                    'active' => false,
                ]);
            }

            // Copy images
            foreach ($original->images as $i => $image) {
                ProductImage::create([
                    'product_id' => $copy->id,
                    'src' => $image->src,
                    'alt' => $image->alt,
                    'color_code' => $image->color_code,
                    'sort_order' => $image->sort_order,
                ]);
            }

            // Copy collections
            if ($original->collections->isNotEmpty()) {
                $copy->collections()->sync($original->collections->pluck('id')->all());
            }

            // Copy tags
            $tags = DB::table('product_tags')->where('product_id', $id)->pluck('tag')->all();
            foreach ($tags as $tag) {
                DB::table('product_tags')->insert(['product_id' => $copy->id, 'tag' => $tag]);
            }

            AuditService::record('product', $copy->id, 'duplicated', null, ['originalId' => $id, 'name' => $copy->name], $actor->id);

            return self::getProduct($copy->id);
        });
    }

    public static function deleteProduct(string $id, User $actor): void
    {
        $product = Product::findOrFail($id);

        if ($product->has_sales) {
            throw DomainException::businessRule('Produtos com vendas não podem ser excluídos. Desative o produto.');
        }

        AuditService::record('product', $id, 'deleted', ['name' => $product->name, 'skuBase' => $product->sku_base], null, $actor->id);

        $product->delete();
    }

    public static function getCatalogOptions(): array
    {
        $categories = Category::select('id', 'name', 'parent_id')
            ->orderBy('name')
            ->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'parentId' => $c->parent_id])
            ->values()
            ->all();

        $collections = Collection::select('id', 'name')
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])
            ->values()
            ->all();

        $sizeTables = SizeTable::select('id', 'name', 'garment_type')
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(fn ($st) => ['id' => $st->id, 'name' => $st->name, 'garmentType' => $st->garment_type?->value])
            ->values()
            ->all();

        return [
            'categories' => $categories,
            'collections' => $collections,
            'sizeTables' => $sizeTables,
        ];
    }

    private static function createVariantWithInventory(Product $product, array $variantData, string $skuBase): ProductVariant
    {
        $colorCode = $variantData['colorCode'];
        $size = strtoupper($variantData['size']);
        $sku = self::buildVariantSku($skuBase, $colorCode, $size);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => $sku,
            'color_code' => $colorCode,
            'size' => $size,
            'price_cents' => $variantData['priceCents'] ?? null,
            'wholesale_price_cents' => $variantData['wholesalePriceCents'] ?? null,
            'min_stock' => $variantData['minStock'] ?? 3,
            'active' => $variantData['active'] ?? true,
        ]);

        $initialStock = (int) ($variantData['initialStock'] ?? 0);

        $inv = InventoryItem::create([
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'sku' => $sku,
            'on_hand' => $initialStock,
            'reserved' => 0,
            'min_stock' => $variantData['minStock'] ?? 3,
            'active' => $variantData['active'] ?? true,
        ]);

        if ($initialStock > 0) {
            StockMovement::create([
                'variant_id' => $variant->id,
                'product_id' => $product->id,
                'sku' => $sku,
                'type' => StockMovementType::In->value,
                'qty' => $initialStock,
                'on_hand_after' => $initialStock,
                'reserved_after' => 0,
                'reason' => 'Estoque inicial',
                'idempotency_key' => 'initial:'.$variant->id,
            ]);
        }

        return $variant;
    }

    private static function buildVariantSku(string $skuBase, string $colorCode, string $size): string
    {
        $colorPart = strtoupper(substr(preg_replace('/[^a-zA-Z0-9]/', '', $colorCode), 0, 3));
        $sizePart = strtoupper($size);

        return $skuBase.'-'.$colorPart.'-'.$sizePart;
    }

    private static function generateSlug(string $inputSlug, string $name, ?string $ignoreId): string
    {
        $base = $inputSlug !== '' ? $inputSlug : Str::slug($name);
        $slug = $base;
        $i = 1;

        while (Product::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    private static function generateUniqueSkuBase(string $original): string
    {
        $base = $original;
        $i = 2;

        while (Product::where('sku_base', $base)->exists()) {
            $base = $original.'-'.$i;
            $i++;
        }

        return $base;
    }

    private static function saveSlugRedirect(string $entity, string $oldSlug, string $newSlug): void
    {
        if (! SlugRedirect::where('entity', $entity)->where('old_slug', $oldSlug)->exists()) {
            SlugRedirect::create([
                'entity' => $entity,
                'old_slug' => $oldSlug,
                'new_slug' => $newSlug,
            ]);
        }
    }

    private static function syncTags(string $productId, array $tags): void
    {
        DB::table('product_tags')->where('product_id', $productId)->delete();

        foreach (array_unique(array_map('mb_strtolower', $tags)) as $tag) {
            DB::table('product_tags')->insert(['product_id' => $productId, 'tag' => $tag]);
        }
    }

    private static function resolveImageSrc(string $src): string
    {
        if (str_starts_with($src, 'data:image/')) {
            $media = UploadService::storeDataUrl($src);

            return $media ? $media->path : $src;
        }

        return $src;
    }

    public static function formatProductAdmin(Product $p): array
    {
        $tags = DB::table('product_tags')->where('product_id', $p->id)->pluck('tag')->all();

        return [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'shortDescription' => $p->short_description,
            'description' => $p->description,
            'skuBase' => $p->sku_base,
            'brand' => $p->brand,
            'categoryId' => $p->category_id,
            'category' => $p->relationLoaded('category') ? ['id' => $p->category?->id, 'name' => $p->category?->name] : null,
            'tags' => $tags,
            'status' => $p->status?->value,
            'featured' => $p->featured,
            'isNew' => $p->is_new,
            'channel' => $p->channel?->value,
            'costCents' => $p->cost_cents,
            'priceCents' => $p->price_cents,
            'promotion' => $p->promotion_price_cents ? [
                'priceCents' => $p->promotion_price_cents,
                'startsAt' => $p->promotion_starts_at?->toISOString(),
                'endsAt' => $p->promotion_ends_at?->toISOString(),
            ] : null,
            'wholesalePriceCents' => $p->wholesale_price_cents,
            'specs' => $p->specs,
            'sizeTableId' => $p->size_table_id,
            'shipping' => [
                'weightGrams' => $p->weight_grams,
                'lengthCm' => $p->length_cm,
                'widthCm' => $p->width_cm,
                'heightCm' => $p->height_cm,
            ],
            'fiscal' => $p->fiscal,
            'seo' => [
                'title' => $p->seo_title,
                'description' => $p->seo_description,
            ],
            'soldCount' => $p->sold_count,
            'hasSales' => $p->has_sales,
            'publishedAt' => $p->published_at?->toISOString(),
            'colors' => $p->relationLoaded('colors') ? $p->colors->map(fn ($c) => [
                'id' => $c->id,
                'code' => $c->code,
                'name' => $c->name,
                'hex' => $c->hex,
            ])->values()->all() : [],
            'variants' => $p->relationLoaded('variants') ? $p->variants->map(fn ($v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'colorCode' => $v->color_code,
                'size' => $v->size,
                'priceCents' => $v->price_cents,
                'minStock' => $v->min_stock,
                'active' => $v->active,
                'inventory' => $v->inventoryItem ? [
                    'onHand' => $v->inventoryItem->on_hand,
                    'reserved' => $v->inventoryItem->reserved,
                    'available' => $v->inventoryItem->on_hand - $v->inventoryItem->reserved,
                ] : null,
            ])->values()->all() : [],
            'images' => $p->relationLoaded('images') ? $p->images->map(fn ($img) => [
                'id' => $img->id,
                'src' => $img->src,
                'alt' => $img->alt,
                'colorCode' => $img->color_code,
                'sortOrder' => $img->sort_order,
            ])->values()->all() : [],
            'collectionIds' => $p->relationLoaded('collections') ? $p->collections->pluck('id')->all() : [],
            'createdAt' => $p->created_at?->toISOString(),
            'updatedAt' => $p->updated_at?->toISOString(),
        ];
    }
}

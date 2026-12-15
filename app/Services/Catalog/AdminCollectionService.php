<?php

namespace App\Services\Catalog;

use App\Enums\ActiveStatus;
use App\Models\Collection;
use App\Models\Product;
use App\Models\SlugRedirect;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Support\Str;

class AdminCollectionService
{
    public static function listCollections(): array
    {
        return Collection::withCount('products')
            ->with('products:id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn ($c) => self::formatCollection($c, includeProducts: true))
            ->values()
            ->all();
    }

    public static function getCollection(string $id): array
    {
        $collection = Collection::withCount('products')->with('products:id,name,slug,status,price_cents')->findOrFail($id);

        return self::formatCollection($collection, includeProducts: true);
    }

    public static function createCollection(array $data, User $actor): array
    {
        $slug = self::generateSlug($data['slug'] ?? '', $data['name'], null);

        $collection = Collection::create([
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? '',
            'banner_image' => $data['bannerImage'] ?? null,
            'banner_image_mobile' => $data['bannerImageMobile'] ?? null,
            'starts_at' => $data['startsAt'] ?? null,
            'ends_at' => $data['endsAt'] ?? null,
            'sort_order' => $data['sortOrder'] ?? 0,
            'status' => $data['status'] ?? ActiveStatus::Active->value,
            'seo_title' => $data['seo']['title'] ?? null,
            'seo_description' => $data['seo']['description'] ?? null,
        ]);

        if (! empty($data['productIds'])) {
            $collection->products()->sync($data['productIds']);
        }

        AuditService::record('collection', $collection->id, 'created', null, ['name' => $collection->name], $actor->id);

        return self::formatCollection($collection->loadCount('products'));
    }

    public static function updateCollection(string $id, array $data, User $actor): array
    {
        $collection = Collection::findOrFail($id);

        $newSlug = self::generateSlug($data['slug'] ?? '', $data['name'] ?? $collection->name, $id);

        if ($newSlug !== $collection->slug) {
            self::saveSlugRedirect('collection', $collection->slug, $collection->id);
        }

        $before = ['name' => $collection->name, 'slug' => $collection->slug];

        $collection->update([
            'name' => $data['name'] ?? $collection->name,
            'slug' => $newSlug,
            'description' => $data['description'] ?? $collection->description,
            'banner_image' => array_key_exists('bannerImage', $data) ? $data['bannerImage'] : $collection->banner_image,
            'banner_image_mobile' => array_key_exists('bannerImageMobile', $data) ? $data['bannerImageMobile'] : $collection->banner_image_mobile,
            'starts_at' => array_key_exists('startsAt', $data) ? $data['startsAt'] : $collection->starts_at,
            'ends_at' => array_key_exists('endsAt', $data) ? $data['endsAt'] : $collection->ends_at,
            'sort_order' => $data['sortOrder'] ?? $collection->sort_order,
            'status' => $data['status'] ?? $collection->status->value,
            'seo_title' => $data['seo']['title'] ?? $collection->seo_title,
            'seo_description' => $data['seo']['description'] ?? $collection->seo_description,
        ]);

        if (array_key_exists('productIds', $data)) {
            $collection->products()->sync($data['productIds'] ?? []);
        }

        AuditService::record('collection', $id, 'updated', $before, ['name' => $collection->name, 'slug' => $newSlug], $actor->id);

        return self::formatCollection($collection->loadCount('products'));
    }

    public static function deleteCollection(string $id, User $actor): void
    {
        $collection = Collection::findOrFail($id);

        AuditService::record('collection', $id, 'deleted', ['name' => $collection->name], null, $actor->id);

        $collection->products()->detach();
        $collection->delete();
    }

    public static function listProductOptions(): array
    {
        return Product::select('id', 'name', 'sku_base', 'status')
            ->where('status', '!=', 'inactive')
            ->orderBy('name')
            ->get()
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'skuBase' => $p->sku_base, 'status' => $p->status?->value])
            ->values()
            ->all();
    }

    private static function generateSlug(string $inputSlug, string $name, ?string $ignoreId): string
    {
        $base = $inputSlug !== '' ? $inputSlug : Str::slug($name);
        $slug = $base;
        $i = 1;

        while (Collection::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    private static function saveSlugRedirect(string $entity, string $oldSlug, string $targetId): void
    {
        if (! SlugRedirect::where('entity', $entity)->where('old_slug', $oldSlug)->exists()) {
            SlugRedirect::create([
                'entity' => $entity,
                'old_slug' => $oldSlug,
                'target_id' => $targetId,
            ]);
        }
    }

    private static function formatCollection(Collection $c, bool $includeProducts = false): array
    {
        $data = [
            'id' => $c->id,
            'name' => $c->name,
            'slug' => $c->slug,
            'description' => $c->description,
            'bannerImage' => $c->banner_image,
            'bannerImageMobile' => $c->banner_image_mobile,
            'startsAt' => $c->starts_at?->toISOString(),
            'endsAt' => $c->ends_at?->toISOString(),
            'sortOrder' => $c->sort_order,
            'status' => $c->status?->value,
            'seo' => [
                'title' => $c->seo_title,
                'description' => $c->seo_description,
            ],
            'productCount' => $c->products_count ?? 0,
            'createdAt' => $c->created_at?->toISOString(),
            'updatedAt' => $c->updated_at?->toISOString(),
        ];

        if ($includeProducts && $c->relationLoaded('products')) {
            $data['productIds'] = $c->products->pluck('id')->all();
        }

        return $data;
    }
}

<?php

namespace App\Services\Catalog;

use App\Enums\ActiveStatus;
use App\Exceptions\DomainException;
use App\Models\Category;
use App\Models\SlugRedirect;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Support\Str;

class AdminCategoryService
{
    public static function listCategories(): array
    {
        return Category::withCount('products')
            ->with(['children' => fn ($q) => $q->withCount('products')->orderBy('sort_order')->orderBy('name')])
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn ($c) => self::formatCategory($c, includeChildren: true))
            ->values()
            ->all();
    }

    public static function getCategory(string $id): array
    {
        $category = Category::with(['children', 'sizeTables:id,name'])->findOrFail($id);

        return self::formatCategory($category, includeChildren: true, includeSizeTables: true);
    }

    public static function createCategory(array $data, User $actor): array
    {
        $slug = self::generateSlug($data['slug'] ?? '', $data['name'], null);

        $category = Category::create([
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? '',
            'image' => $data['image'] ?? null,
            'banner_image' => $data['bannerImage'] ?? null,
            'parent_id' => $data['parentId'] ?? null,
            'sort_order' => $data['sortOrder'] ?? 0,
            'status' => $data['status'] ?? ActiveStatus::Active->value,
            'seo_title' => $data['seo']['title'] ?? null,
            'seo_description' => $data['seo']['description'] ?? null,
        ]);

        AuditService::record('category', $category->id, 'created', null, ['name' => $category->name], $actor->id);

        return self::formatCategory($category);
    }

    public static function updateCategory(string $id, array $data, User $actor): array
    {
        $category = Category::findOrFail($id);

        $newSlug = self::generateSlug($data['slug'] ?? '', $data['name'] ?? $category->name, $id);

        if ($newSlug !== $category->slug) {
            self::saveSlugRedirect('category', $category->slug, $category->id);
        }

        $before = ['name' => $category->name, 'slug' => $category->slug];

        $category->update([
            'name' => $data['name'] ?? $category->name,
            'slug' => $newSlug,
            'description' => $data['description'] ?? $category->description,
            'image' => array_key_exists('image', $data) ? $data['image'] : $category->image,
            'banner_image' => array_key_exists('bannerImage', $data) ? $data['bannerImage'] : $category->banner_image,
            'parent_id' => array_key_exists('parentId', $data) ? $data['parentId'] : $category->parent_id,
            'sort_order' => $data['sortOrder'] ?? $category->sort_order,
            'status' => $data['status'] ?? $category->status->value,
            'seo_title' => $data['seo']['title'] ?? $category->seo_title,
            'seo_description' => $data['seo']['description'] ?? $category->seo_description,
        ]);

        AuditService::record('category', $id, 'updated', $before, ['name' => $category->name, 'slug' => $newSlug], $actor->id);

        return self::formatCategory($category->fresh());
    }

    public static function deleteCategory(string $id, User $actor): void
    {
        $category = Category::withCount(['products', 'children'])->findOrFail($id);

        if ($category->products_count > 0) {
            throw DomainException::conflict('Esta categoria possui produtos. Mova os produtos antes de excluir.');
        }

        if ($category->children_count > 0) {
            throw DomainException::conflict('Esta categoria possui subcategorias. Remova as subcategorias antes de excluir.');
        }

        if ($category->rule !== null) {
            throw DomainException::forbidden('Categorias do sistema não podem ser excluídas.');
        }

        AuditService::record('category', $id, 'deleted', ['name' => $category->name], null, $actor->id);
        $category->delete();
    }

    public static function applySubcategoryChanges(string $id, array $subcategoryIds, User $actor): array
    {
        $parent = Category::findOrFail($id);

        Category::whereIn('id', $subcategoryIds)->update(['parent_id' => $id]);

        AuditService::record('category', $id, 'subcategories_updated', null, ['subcategoryIds' => $subcategoryIds], $actor->id);

        return self::formatCategory($parent->load('children'));
    }

    private static function generateSlug(string $inputSlug, string $name, ?string $ignoreId): string
    {
        $base = $inputSlug !== '' ? $inputSlug : Str::slug($name);

        $slug = $base;
        $i = 1;

        while (Category::where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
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

    private static function formatCategory(Category $c, bool $includeChildren = false, bool $includeSizeTables = false): array
    {
        $data = [
            'id' => $c->id,
            'name' => $c->name,
            'slug' => $c->slug,
            'description' => $c->description,
            'image' => $c->image,
            'bannerImage' => $c->banner_image,
            'parentId' => $c->parent_id,
            'sortOrder' => $c->sort_order,
            'status' => $c->status?->value,
            'rule' => $c->rule,
            'productCount' => $c->products_count ?? 0,
            'seo' => [
                'title' => $c->seo_title,
                'description' => $c->seo_description,
            ],
            'createdAt' => $c->created_at?->toISOString(),
            'updatedAt' => $c->updated_at?->toISOString(),
        ];

        if ($includeChildren && $c->relationLoaded('children')) {
            $data['children'] = $c->children->map(fn ($ch) => self::formatCategory($ch))->values()->all();
        }

        if ($includeSizeTables && $c->relationLoaded('sizeTables')) {
            $data['sizeTables'] = $c->sizeTables->map(fn ($st) => ['id' => $st->id, 'name' => $st->name])->values()->all();
        }

        return $data;
    }
}

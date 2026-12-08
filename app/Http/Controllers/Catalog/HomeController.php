<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\ActiveStatus;
use App\Enums\BannerPlacement;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Product;
use App\Services\Catalog\ProductSummaryBuilder;
use App\Services\Catalog\SettingsService;
use Illuminate\Http\JsonResponse;

class HomeController extends Controller
{
    /** Retornar dados da home. */
    public function __invoke(): JsonResponse
    {
        $payments = SettingsService::payments();
        $appearance = SettingsService::appearance();
        $returnsSettings = SettingsService::returns();

        // Banners
        $heroBanners = Banner::where('placement', BannerPlacement::Hero)
            ->where('status', ActiveStatus::Active)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($b) => [
                'id' => $b->id,
                'title' => $b->title,
                'subtitle' => $b->subtitle,
                'eyebrow' => $b->eyebrow,
                'imageDesktop' => $b->image_desktop,
                'imageMobile' => $b->image_mobile,
                'imageAlt' => $b->image_alt,
                'link' => $b->link,
                'buttonLabel' => $b->button_label,
                'textTone' => $b->text_tone,
                'align' => $b->align,
            ]);

        $secondaryBanner = Banner::where('placement', BannerPlacement::Secondary)
            ->where('status', ActiveStatus::Active)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))
            ->orderBy('sort_order')
            ->first();

        // Active sections
        $homeSections = collect($appearance['homeSections'] ?? [])
            ->filter(fn ($s) => ($s['enabled'] ?? true))
            ->pluck('type')
            ->all();

        $sections = [];

        foreach ($homeSections as $type) {
            $section = match ($type) {
                'new_arrivals' => [
                    'type' => 'new_arrivals',
                    'products' => $this->loadProducts(['is_new' => true], $payments),
                ],
                'featured' => [
                    'type' => 'featured',
                    'products' => $this->loadProducts(['featured' => true], $payments),
                ],
                'best_sellers' => [
                    'type' => 'best_sellers',
                    'products' => $this->loadProducts(['best_sellers' => true], $payments),
                ],
                'on_sale' => [
                    'type' => 'on_sale',
                    'products' => $this->loadProducts(['on_sale' => true], $payments),
                ],
                'categories' => [
                    'type' => 'categories',
                    'categories' => $this->loadCategories(),
                ],
                'collections' => [
                    'type' => 'collections',
                    'collections' => $this->loadCollections($appearance['featuredCollectionIds'] ?? []),
                ],
                default => null,
            };

            if ($section !== null) {
                $sections[] = $section;
            }
        }

        // If no sections configured, return defaults
        if (empty($sections)) {
            $sections = [
                ['type' => 'featured', 'products' => $this->loadProducts(['featured' => true], $payments)],
                ['type' => 'new_arrivals', 'products' => $this->loadProducts(['is_new' => true], $payments)],
                ['type' => 'collections', 'collections' => $this->loadCollections([])],
                ['type' => 'categories', 'categories' => $this->loadCategories()],
            ];
        }

        return response()->json(['data' => [
            'heroBanners' => $heroBanners,
            'secondaryBanner' => $secondaryBanner ? [
                'id' => $secondaryBanner->id,
                'title' => $secondaryBanner->title,
                'subtitle' => $secondaryBanner->subtitle,
                'imageDesktop' => $secondaryBanner->image_desktop,
                'imageMobile' => $secondaryBanner->image_mobile,
                'imageAlt' => $secondaryBanner->image_alt,
                'link' => $secondaryBanner->link,
                'buttonLabel' => $secondaryBanner->button_label,
            ] : null,
            'announcements' => $appearance['announcements'] ?? [],
            'benefits' => $appearance['benefits'] ?? [],
            'sections' => $sections,
            'settings' => [
                'pixDiscountPercent' => (float) ($payments['pixDiscountPercent'] ?? 5),
                'freeShippingMinCents' => (int) (SettingsService::shipping()['freeShipping']['minSubtotalCents'] ?? 39900),
                'returnsWindowDays' => (int) ($returnsSettings['windowDays'] ?? 30),
            ],
        ]]);
    }

    private function loadProducts(array $filters, array $payments): array
    {
        $query = Product::visible()
            ->whereHas('category', fn ($q) => $q->active())
            ->with(['colors', 'images', 'variants.inventoryItem', 'category']);

        if (! empty($filters['is_new'])) {
            $query->where('is_new', true);
        }
        if (! empty($filters['featured'])) {
            $query->where('featured', true);
        }
        if (! empty($filters['best_sellers'])) {
            $query->orderBy('sold_count', 'desc');
        }
        if (! empty($filters['on_sale'])) {
            $query->whereNotNull('promotion_price_cents')
                ->where('promotion_price_cents', '<', \DB::raw('price_cents'))
                ->where(fn ($q) => $q->whereNull('promotion_starts_at')->orWhere('promotion_starts_at', '<=', now()))
                ->where(fn ($q) => $q->whereNull('promotion_ends_at')->orWhere('promotion_ends_at', '>=', now()));
        }

        $products = $query->limit(12)->get();

        return ProductSummaryBuilder::buildMany($products, $payments);
    }

    private function loadCategories(): array
    {
        return Category::active()
            ->whereNull('parent_id')
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'image' => $c->image,
                'description' => $c->description,
            ])
            ->all();
    }

    private function loadCollections(array $featuredIds): array
    {
        $query = Collection::live()->orderBy('name');

        if (! empty($featuredIds)) {
            $query->whereIn('id', $featuredIds);
        } else {
            $query->limit(6);
        }

        return $query->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'slug' => $c->slug,
                'description' => $c->description ?? null,
            ])
            ->all();
    }
}

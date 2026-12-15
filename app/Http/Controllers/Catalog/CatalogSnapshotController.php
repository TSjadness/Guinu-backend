<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\ReviewStatus;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Collection;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\SizeTable;
use App\Models\SlugRedirect;
use App\Services\Catalog\SettingsService;
use App\Services\Payment\PaymentSettingsService;
use App\Support\StoreProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * Snapshot completo do catálogo de varejo para o frontend (loja).
 *
 * O frontend (Guinu-frontend) foi desenhado sobre um CatalogSnapshot único:
 * carrega todas as entidades de uma vez e computa home, navegação, listagem e
 * página de produto em memória. Este endpoint devolve exatamente esse snapshot,
 * mapeado para os tipos TypeScript em `src/types`, para que `loadCatalogSnapshot`
 * (ramo "api") apenas monte o objeto, preservando toda a lógica `build*`.
 *
 * Observações:
 *  - Somente produtos de varejo visíveis (status active, canal != wholesale).
 *  - Avaliações apenas aprovadas (as únicas exibidas na loja).
 *  - `settings` é completo: os fragmentos persistidos (payments/shipping/returns/
 *    appearance) sobrescrevem um padrão completo definido aqui. Campos ainda não
 *    persistidos no backend usam o padrão oficial da loja.
 */
class CatalogSnapshotController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $products = Product::visible()
            ->whereHas('category', fn ($q) => $q->active())
            ->with(['colors', 'images', 'variants', 'collections', 'category'])
            ->get();

        $variantIds = $products->flatMap(fn (Product $p) => $p->variants->pluck('id'))->all();

        return response()->json(['data' => [
            'products' => $products->map(fn (Product $p) => $this->mapProduct($p))->all(),
            'categories' => Category::orderBy('sort_order')->get()->map(fn (Category $c) => $this->mapCategory($c))->all(),
            'collections' => Collection::orderBy('sort_order')->get()->map(fn (Collection $c) => $this->mapCollection($c))->all(),
            'inventory' => InventoryItem::whereIn('variant_id', $variantIds)->get()->map(fn (InventoryItem $i) => $this->mapInventory($i))->all(),
            'banners' => Banner::orderBy('sort_order')->get()->map(fn (Banner $b) => $this->mapBanner($b))->all(),
            'settings' => $this->settings(),
            'sizeTables' => SizeTable::with('categories:id')->get()->map(fn (SizeTable $t) => $this->mapSizeTable($t))->all(),
            'reviews' => Review::where('status', ReviewStatus::Approved)->latest()->get()->map(fn (Review $r) => $this->mapReview($r))->all(),
            'slugRedirects' => SlugRedirect::get()->map(fn (SlugRedirect $s) => $this->mapSlugRedirect($s))->all(),
        ]]);
    }

    private function iso(?Carbon $date): ?string
    {
        return $date?->toISOString();
    }

    /** @return array<string, mixed> */
    private function mapProduct(Product $p): array
    {
        $data = [
            'id' => $p->id,
            'createdAt' => $this->iso($p->created_at),
            'updatedAt' => $this->iso($p->updated_at),
            'name' => $p->name,
            'slug' => $p->slug,
            'shortDescription' => $p->short_description ?? '',
            'description' => $p->description ?? '',
            'skuBase' => $p->sku_base,
            'brand' => $p->brand ?? '',
            'categoryId' => $p->category_id,
            'collectionIds' => $p->collections->pluck('id')->all(),
            'tags' => [],
            'status' => $p->status->value,
            'featured' => (bool) $p->featured,
            'isNew' => (bool) $p->is_new,
            'channel' => $p->channel->value,
            'costCents' => (int) $p->cost_cents,
            'priceCents' => (int) $p->price_cents,
            'wholesale' => [
                'priceCents' => $p->wholesale_price_cents !== null ? (int) $p->wholesale_price_cents : null,
                'closedGrid' => $p->wholesale_closed_grid ?? (object) [],
            ],
            'colors' => $p->colors->map(fn ($c) => [
                'code' => $c->code,
                'name' => $c->name,
                'hex' => $c->hex,
            ])->all(),
            'sizes' => $p->variants->where('active', true)->pluck('size')->unique()->values()->all(),
            'variants' => $p->variants->map(fn ($v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'colorCode' => $v->color_code,
                'size' => $v->size,
                'priceCents' => $v->price_cents !== null ? (int) $v->price_cents : null,
                'wholesalePriceCents' => $v->wholesale_price_cents !== null ? (int) $v->wholesale_price_cents : null,
                'minStock' => (int) $v->min_stock,
                'active' => (bool) $v->active,
            ])->values()->all(),
            'images' => $p->images->map(fn ($img) => [
                'id' => $img->id,
                'src' => $img->src,
                'alt' => $img->alt ?? '',
                'colorCode' => $img->color_code,
                'sortOrder' => (int) $img->sort_order,
            ])->values()->all(),
            'specs' => $p->specs ?? (object) [],
            'sizeTableId' => $p->size_table_id,
            'shipping' => [
                'weightGrams' => (int) $p->weight_grams,
                'lengthCm' => (int) $p->length_cm,
                'widthCm' => (int) $p->width_cm,
                'heightCm' => (int) $p->height_cm,
            ],
            'fiscal' => $p->fiscal ?? (object) [],
            'seo' => $this->seo($p->seo_title, $p->seo_description, $p->seo_og_image),
            'soldCount' => (int) $p->sold_count,
            'hasSales' => (bool) $p->has_sales,
            'publishedAt' => $this->iso($p->published_at),
        ];

        if ($p->promotion_price_cents !== null) {
            $data['promotion'] = [
                'priceCents' => (int) $p->promotion_price_cents,
                'startsAt' => $this->iso($p->promotion_starts_at),
                'endsAt' => $this->iso($p->promotion_ends_at),
            ];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function mapCategory(Category $c): array
    {
        return [
            'id' => $c->id,
            'createdAt' => $this->iso($c->created_at),
            'updatedAt' => $this->iso($c->updated_at),
            'name' => $c->name,
            'slug' => $c->slug,
            'description' => $c->description ?? '',
            'image' => $c->image,
            'bannerImage' => $c->banner_image,
            'parentId' => $c->parent_id,
            'sortOrder' => (int) $c->sort_order,
            'status' => $c->status->value,
            'rule' => $c->rule,
            'seo' => $this->seo($c->seo_title, $c->seo_description, $c->seo_og_image),
        ];
    }

    /** @return array<string, mixed> */
    private function mapCollection(Collection $c): array
    {
        return [
            'id' => $c->id,
            'createdAt' => $this->iso($c->created_at),
            'updatedAt' => $this->iso($c->updated_at),
            'name' => $c->name,
            'slug' => $c->slug,
            'description' => $c->description ?? '',
            'bannerImage' => $c->banner_image,
            'bannerImageMobile' => $c->banner_image_mobile,
            'startsAt' => $this->iso($c->starts_at),
            'endsAt' => $this->iso($c->ends_at),
            'sortOrder' => (int) $c->sort_order,
            'status' => $c->status->value,
            'seo' => $this->seo($c->seo_title, $c->seo_description, $c->seo_og_image),
        ];
    }

    /** @return array<string, mixed> */
    private function mapInventory(InventoryItem $i): array
    {
        return [
            'id' => $i->id,
            'variantId' => $i->variant_id,
            'productId' => $i->product_id,
            'sku' => $i->sku,
            'onHand' => (int) $i->on_hand,
            'reserved' => (int) $i->reserved,
            'minStock' => (int) $i->min_stock,
            'updatedAt' => $this->iso($i->updated_at),
        ];
    }

    /** @return array<string, mixed> */
    private function mapBanner(Banner $b): array
    {
        return [
            'id' => $b->id,
            'createdAt' => $this->iso($b->created_at),
            'updatedAt' => $this->iso($b->updated_at),
            'placement' => $b->placement->value,
            'title' => $b->title,
            'subtitle' => $b->subtitle,
            'eyebrow' => $b->eyebrow,
            'imageDesktop' => $b->image_desktop,
            'imageMobile' => $b->image_mobile,
            'imageAlt' => $b->image_alt ?? '',
            'link' => $b->link ?? '',
            'buttonLabel' => $b->button_label,
            'textTone' => $b->text_tone,
            'align' => $b->align,
            'sortOrder' => (int) $b->sort_order,
            'startsAt' => $this->iso($b->starts_at),
            'endsAt' => $this->iso($b->ends_at),
            'status' => $b->status->value,
        ];
    }

    /** @return array<string, mixed> */
    private function mapSizeTable(SizeTable $t): array
    {
        return [
            'id' => $t->id,
            'createdAt' => $this->iso($t->created_at),
            'updatedAt' => $this->iso($t->updated_at),
            'name' => $t->name,
            'garmentType' => $t->garment_type->value,
            'columns' => $t->columns ?? [],
            'rows' => $t->rows ?? [],
            'image' => $t->image,
            'howToMeasure' => $t->how_to_measure ?? [],
            'notes' => $t->notes ?? '',
            'categoryIds' => $t->categories->pluck('id')->all(),
            'fitRule' => $t->fit_rule ?? (object) [],
            'status' => $t->status->value,
        ];
    }

    /** @return array<string, mixed> */
    private function mapReview(Review $r): array
    {
        $data = [
            'id' => $r->id,
            'createdAt' => $this->iso($r->created_at),
            'updatedAt' => $this->iso($r->updated_at),
            'productId' => $r->product_id,
            'customerId' => $r->customer_id,
            'orderId' => $r->order_id,
            'authorName' => $r->author_name,
            'rating' => (int) $r->rating,
            'title' => $r->title ?? '',
            'body' => $r->body ?? '',
            'status' => $r->status->value,
            'isDemo' => (bool) $r->is_demo,
        ];

        if ($r->reply_body !== null) {
            $data['reply'] = [
                'body' => $r->reply_body,
                'at' => $this->iso($r->reply_at),
                'by' => $r->reply_by,
            ];
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function mapSlugRedirect(SlugRedirect $s): array
    {
        return [
            'id' => $s->id,
            'entity' => $s->entity,
            'oldSlug' => $s->old_slug,
            'targetId' => $s->target_id,
            'createdAt' => $this->iso($s->created_at),
        ];
    }

    /** @return array{title: string, description: string, ogImage: string} */
    private function seo(?string $title, ?string $description, ?string $ogImage): array
    {
        return [
            'title' => $title ?? '',
            'description' => $description ?? '',
            'ogImage' => $ogImage ?? '',
        ];
    }

    /**
     * Settings completo: padrão oficial sobrescrito pelos fragmentos persistidos.
     *
     * @return array<string, mixed>
     */
    private function settings(): array
    {
        $payments = SettingsService::payments();
        $gateway = PaymentSettingsService::credentials();
        $shipping = SettingsService::shipping();
        $returns = SettingsService::returns();
        $checkout = SettingsService::checkout();
        $appearance = SettingsService::appearance();

        return [
            'id' => 'main',
            'store' => StoreProfile::current(),
            'checkout' => [
                'guestCheckout' => (bool) ($checkout['guestCheckout'] ?? true),
            ],
            'payments' => [
                'enabledMethods' => $payments['enabledMethods'] ?? ['pix', 'credit_card', 'debit_card'],
                'pixDiscountPercent' => (float) ($payments['pixDiscountPercent'] ?? 5),
                'pixExpirationMinutes' => (int) ($payments['pixExpirationMinutes'] ?? 30),
                'boletoDueDays' => (int) ($payments['boletoDueDays'] ?? 2),
                'cardReservationMinutes' => (int) ($payments['cardReservationMinutes'] ?? 15),
                'maxInstallments' => (int) ($payments['maxInstallments'] ?? 6),
                'interestFreeInstallments' => (int) ($payments['interestFreeInstallments'] ?? 3),
                'monthlyInterestPercent' => (float) ($payments['monthlyInterestPercent'] ?? 2.49),
                'minInstallmentCents' => (int) ($payments['minInstallmentCents'] ?? 5000),
                'fees' => $payments['fees'] ?? (object) [],
                // Credenciais públicas do gateway para o checkout transparente
                // (public key do Mercado Pago, usada pelo MP.js para tokenizar o
                // cartão). Nunca inclui o access token nem o webhook secret.
                'gateway' => [
                    'provider' => 'mercadopago',
                    'publicKey' => $gateway['publicKey'],
                    'environment' => $gateway['environment'],
                ],
            ],
            'shipping' => [
                'originZipCode' => $shipping['origin']['zipCode'] ?? '01153000',
                'methods' => $shipping['methods'] ?? [],
                'freeShipping' => $shipping['freeShipping'] ?? [
                    'enabled' => true,
                    'minSubtotalCents' => 39900,
                    'states' => [],
                    'method' => 'pac',
                ],
                'handlingDays' => (int) ($shipping['handlingDays'] ?? 1),
            ],
            'wholesale' => [
                'enabled' => true,
                'minQty' => 0,
                'minSubtotalCents' => 0,
                'tiers' => [],
                'paymentMethods' => ['pix', 'credit_card'],
                'freeShipping' => ['enabled' => false, 'minSubtotalCents' => 0, 'states' => [], 'method' => 'pac'],
                'stockNotice' => '',
            ],
            'returns' => [
                'windowDays' => (int) ($returns['windowDays'] ?? 30),
            ],
            'uploads' => [
                'maxSizeMb' => 5,
            ],
            'fiscal' => [
                'series' => '1',
                'taxRegime' => 'simples',
                'defaultCfop' => '5102',
                'defaultNcm' => '',
            ],
            'seo' => [
                'titleTemplate' => '%s · GUINU ATACADÃO',
                'defaultTitle' => 'GUINU ATACADÃO',
                'defaultDescription' => 'Atacado e varejo de moda direto de Santa Cruz do Capibaribe (PE).',
                'ogImage' => '',
            ],
            'appearance' => [
                'announcements' => $appearance['announcements'] ?? [],
                'benefits' => $appearance['benefits'] ?? [],
                'about' => ['title' => '', 'text' => '', 'image' => ''],
                'newsletter' => ['title' => 'Novidades e ofertas', 'text' => 'Assine e receba lançamentos e promoções.'],
                'featuredCollectionIds' => $appearance['featuredCollectionIds'] ?? [],
                'homeSections' => $this->homeSections($appearance['homeSections'] ?? []),
            ],
            'pages' => [],
            'commissions' => [
                'enabled' => false,
                'note' => '',
            ],
            'updatedAt' => $this->iso(SettingsService::main()->updated_at ?? now()),
        ];
    }

    /**
     * Normaliza as seções da home para o shape do frontend ({ key, title, enabled }).
     * O backend persiste `type`; o frontend espera `key`.
     *
     * @param  array<int, array<string, mixed>>  $sections
     * @return array<int, array{key: string, title: string, enabled: bool}>
     */
    private function homeSections(array $sections): array
    {
        return collect($sections)->map(fn ($s) => [
            'key' => (string) ($s['key'] ?? $s['type'] ?? ''),
            'title' => (string) ($s['title'] ?? ''),
            'enabled' => (bool) ($s['enabled'] ?? true),
        ])->all();
    }
}

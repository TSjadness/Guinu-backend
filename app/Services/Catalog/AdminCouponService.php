<?php

namespace App\Services\Catalog;

use App\Enums\ActiveStatus;
use App\Exceptions\DomainException;
use App\Models\Category;
use App\Models\Collection;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AdminCouponService
{
    public static function listCoupons(array $params): LengthAwarePaginator
    {
        $q = Coupon::withCount([
            'usages as reserved_count' => fn ($q) => $q->where('status', 'reserved'),
            'usages as confirmed_count' => fn ($q) => $q->where('status', 'confirmed'),
        ])
            ->withSum(['usages as discounted_cents' => fn ($q) => $q->where('status', 'confirmed')], 'discount_cents')
            ->with(['categories:id,name', 'collections:id,name'])
            ->orderBy('created_at', 'desc');

        if (! empty($params['q'])) {
            $term = '%'.mb_strtoupper(trim($params['q'])).'%';
            $q->where(function ($query) use ($term, $params): void {
                $query->where('code', 'LIKE', $term)
                    ->orWhere('name', 'LIKE', '%'.mb_strtolower(trim($params['q'])).'%');
            });
        }

        if (! empty($params['status'])) {
            $q->where('status', $params['status']);
        }

        if (! empty($params['type'])) {
            $q->where('type', $params['type']);
        }

        $perPage = min(50, max(1, (int) ($params['perPage'] ?? 20)));

        return $q->paginate($perPage);
    }

    public static function getCoupon(string $id): array
    {
        $coupon = Coupon::withCount([
            'usages as reserved_count' => fn ($q) => $q->where('status', 'reserved'),
            'usages as confirmed_count' => fn ($q) => $q->where('status', 'confirmed'),
        ])->with(['categories:id,name', 'collections:id,name', 'products:id,name'])->findOrFail($id);

        return self::formatCoupon($coupon, full: true);
    }

    public static function createCoupon(array $data, User $actor): array
    {
        $code = strtoupper(trim($data['code']));

        if (Coupon::where('code', $code)->exists()) {
            throw DomainException::conflict('Este código de cupom já está em uso.');
        }

        $coupon = Coupon::create([
            'name' => $data['name'],
            'code' => $code,
            'description' => $data['description'] ?? '',
            'type' => $data['type'],
            'value' => $data['value'] ?? 0,
            'min_subtotal_cents' => $data['minSubtotalCents'] ?? 0,
            'usage_limit' => $data['usageLimit'] ?? null,
            'per_customer_limit' => $data['perCustomerLimit'] ?? null,
            'starts_at' => $data['startsAt'] ?? null,
            'ends_at' => $data['endsAt'] ?? null,
            'channel' => $data['channel'] ?? 'retail',
            'combinable_with_promotions' => $data['combinableWithPromotions'] ?? false,
            'status' => $data['status'] ?? ActiveStatus::Active->value,
        ]);

        $coupon->categories()->sync($data['categoryIds'] ?? []);
        $coupon->collections()->sync($data['collectionIds'] ?? []);
        $coupon->products()->sync($data['productIds'] ?? []);

        AuditService::record('coupon', $coupon->id, 'created', null, ['code' => $code, 'name' => $coupon->name], $actor->id);

        return self::formatCoupon($coupon->fresh()->load(['categories:id,name', 'collections:id,name', 'products:id,name']), full: true);
    }

    public static function updateCoupon(string $id, array $data, User $actor): array
    {
        $coupon = Coupon::withCount([
            'usages as used_count' => fn ($q) => $q->whereIn('status', ['reserved', 'confirmed']),
        ])->findOrFail($id);

        $before = ['name' => $coupon->name, 'status' => $coupon->status?->value];

        $newCode = strtoupper(trim($data['code'] ?? $coupon->code));

        if ($newCode !== $coupon->code && $coupon->used_count > 0) {
            throw DomainException::businessRule('O código do cupom não pode ser alterado após o primeiro uso.');
        }

        if ($newCode !== $coupon->code && Coupon::where('code', $newCode)->where('id', '!=', $id)->exists()) {
            throw DomainException::conflict('Este código de cupom já está em uso.');
        }

        $usageLimit = $data['usageLimit'] ?? $coupon->usage_limit;
        if ($usageLimit !== null && $coupon->used_count > $usageLimit) {
            throw DomainException::businessRule('O limite de uso não pode ficar abaixo do número atual de usos.');
        }

        $coupon->update([
            'name' => $data['name'] ?? $coupon->name,
            'code' => $newCode,
            'description' => $data['description'] ?? $coupon->description,
            'type' => $data['type'] ?? $coupon->type->value,
            'value' => $data['value'] ?? $coupon->value,
            'min_subtotal_cents' => $data['minSubtotalCents'] ?? $coupon->min_subtotal_cents,
            'usage_limit' => $usageLimit,
            'per_customer_limit' => $data['perCustomerLimit'] ?? $coupon->per_customer_limit,
            'starts_at' => array_key_exists('startsAt', $data) ? $data['startsAt'] : $coupon->starts_at,
            'ends_at' => array_key_exists('endsAt', $data) ? $data['endsAt'] : $coupon->ends_at,
            'channel' => $data['channel'] ?? $coupon->channel,
            'combinable_with_promotions' => $data['combinableWithPromotions'] ?? $coupon->combinable_with_promotions,
            'status' => $data['status'] ?? $coupon->status->value,
        ]);

        if (array_key_exists('categoryIds', $data)) {
            $coupon->categories()->sync($data['categoryIds'] ?? []);
        }
        if (array_key_exists('collectionIds', $data)) {
            $coupon->collections()->sync($data['collectionIds'] ?? []);
        }
        if (array_key_exists('productIds', $data)) {
            $coupon->products()->sync($data['productIds'] ?? []);
        }

        AuditService::record('coupon', $id, 'updated', $before, ['code' => $newCode], $actor->id);

        return self::getCoupon($id);
    }

    public static function setStatus(string $id, string $status, User $actor): array
    {
        $coupon = Coupon::findOrFail($id);

        $allowed = [ActiveStatus::Active->value, ActiveStatus::Inactive->value];
        if (! in_array($status, $allowed, true)) {
            throw DomainException::validation('Status inválido.');
        }

        $before = ['status' => $coupon->status?->value];
        $coupon->status = ActiveStatus::from($status);
        $coupon->save();

        AuditService::record('coupon', $id, 'status_changed', $before, ['status' => $status], $actor->id);

        return self::formatCoupon($coupon);
    }

    public static function deleteCoupon(string $id, User $actor): void
    {
        $coupon = Coupon::withCount([
            'usages as used_count' => fn ($q) => $q->whereIn('status', ['reserved', 'confirmed']),
        ])->findOrFail($id);

        if ($coupon->used_count > 0) {
            throw DomainException::businessRule('Cupons com uso registrado não podem ser excluídos. Desative-o.');
        }

        AuditService::record('coupon', $id, 'deleted', ['code' => $coupon->code, 'name' => $coupon->name], null, $actor->id);

        $coupon->categories()->detach();
        $coupon->collections()->detach();
        $coupon->products()->detach();
        $coupon->delete();
    }

    public static function getScopeOptions(): array
    {
        return [
            'categories' => Category::select('id', 'name', 'parent_id', 'rule', 'sort_order')->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'parentId' => $c->parent_id, 'rule' => $c->rule, 'sortOrder' => (int) $c->sort_order])
                ->values()->all(),
            'collections' => Collection::select('id', 'name', 'sort_order')->where('status', 'active')->orderBy('sort_order')->orderBy('name')->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'sortOrder' => (int) $c->sort_order])
                ->values()->all(),
            'products' => Product::select('id', 'name', 'sku_base')->where('status', 'active')->orderBy('name')->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'skuBase' => $p->sku_base])
                ->values()->all(),
        ];
    }

    public static function formatCoupon(Coupon $c, bool $full = false): array
    {
        $usedCount = ($c->reserved_count ?? 0) + ($c->confirmed_count ?? 0);

        $data = [
            'id' => $c->id,
            'name' => $c->name,
            'code' => $c->code,
            'description' => $c->description,
            'type' => $c->type?->value,
            'value' => $c->value,
            'minSubtotalCents' => $c->min_subtotal_cents,
            'usageLimit' => $c->usage_limit,
            'perCustomerLimit' => $c->per_customer_limit,
            'startsAt' => $c->starts_at?->toISOString(),
            'endsAt' => $c->ends_at?->toISOString(),
            'channel' => $c->channel,
            'combinableWithPromotions' => $c->combinable_with_promotions,
            'status' => $c->status?->value,
            'state' => self::deriveCouponState($c),
            'discountedCents' => (int) ($c->discounted_cents ?? 0),
            'usage' => [
                'reserved' => $c->reserved_count ?? 0,
                'confirmed' => $c->confirmed_count ?? 0,
                'total' => $usedCount,
            ],
            'createdAt' => $c->created_at?->toISOString(),
            'updatedAt' => $c->updated_at?->toISOString(),
        ];

        if ($c->relationLoaded('categories')) {
            $data['categoryIds'] = $c->categories->pluck('id')->all();
            $data['collectionIds'] = $c->collections->pluck('id')->all();
            $data['scope'] = array_merge(
                $c->categories->map(fn ($x) => ['type' => 'category', 'id' => $x->id, 'name' => $x->name])->all(),
                $c->collections->map(fn ($x) => ['type' => 'collection', 'id' => $x->id, 'name' => $x->name])->all(),
            );
        }

        if ($full && $c->relationLoaded('products')) {
            $data['productIds'] = $c->products->pluck('id')->all();
            $data['scope'] = array_merge(
                $data['scope'] ?? [],
                $c->products->map(fn ($x) => ['type' => 'product', 'id' => $x->id, 'name' => $x->name])->all(),
            );
        }

        return $data;
    }

    private static function deriveCouponState(Coupon $c): string
    {
        if ($c->status === ActiveStatus::Inactive) {
            return 'inactive';
        }

        $now = now();

        if ($c->ends_at && $c->ends_at < $now) {
            return 'expired';
        }

        $usedCount = ($c->reserved_count ?? 0) + ($c->confirmed_count ?? 0);
        if ($c->usage_limit !== null && $usedCount >= $c->usage_limit) {
            return 'exhausted';
        }

        if ($c->starts_at && $c->starts_at > $now) {
            return 'scheduled';
        }

        return 'active';
    }
}

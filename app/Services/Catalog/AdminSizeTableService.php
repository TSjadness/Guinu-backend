<?php

namespace App\Services\Catalog;

use App\Enums\ActiveStatus;
use App\Enums\GarmentType;
use App\Exceptions\DomainException;
use App\Models\SizeTable;
use App\Models\User;
use App\Services\AuditService;

class AdminSizeTableService
{
    public static function listSizeTables(array $params = []): array
    {
        $q = SizeTable::withCount(['categories', 'products'])->orderBy('name');

        if (! empty($params['status'])) {
            $q->where('status', $params['status']);
        }

        return $q->get()
            ->map(fn ($st) => self::formatSizeTable($st))
            ->values()
            ->all();
    }

    public static function getSizeTable(string $id): array
    {
        $st = SizeTable::withCount(['categories', 'products'])->with('categories:id,name')->findOrFail($id);

        return self::formatSizeTable($st, full: true);
    }

    public static function createSizeTable(array $data, User $actor): array
    {
        $st = SizeTable::create([
            'name' => $data['name'],
            'garment_type' => $data['garmentType'] ?? GarmentType::Other->value,
            'status' => $data['status'] ?? ActiveStatus::Active->value,
            'columns' => $data['columns'] ?? [],
            'rows' => $data['rows'] ?? [],
            'how_to_measure' => $data['howToMeasure'] ?? [],
            'notes' => $data['notes'] ?? '',
            'fit_rule' => $data['fitRule'] ?? null,
        ]);

        if (! empty($data['categoryIds'])) {
            $st->categories()->sync($data['categoryIds']);
        }

        AuditService::record('size_table', $st->id, 'created', null, ['name' => $st->name], $actor->id);

        return self::formatSizeTable($st->loadCount(['categories', 'products'])->load('categories:id,name'), full: true);
    }

    public static function updateSizeTable(string $id, array $data, User $actor): array
    {
        $st = SizeTable::findOrFail($id);

        $before = ['name' => $st->name, 'status' => $st->status?->value];

        $st->update([
            'name' => $data['name'] ?? $st->name,
            'garment_type' => $data['garmentType'] ?? $st->garment_type?->value,
            'status' => $data['status'] ?? $st->status?->value,
            'columns' => $data['columns'] ?? $st->columns,
            'rows' => $data['rows'] ?? $st->rows,
            'how_to_measure' => $data['howToMeasure'] ?? $st->how_to_measure,
            'notes' => array_key_exists('notes', $data) ? ($data['notes'] ?? '') : $st->notes,
            'fit_rule' => array_key_exists('fitRule', $data) ? $data['fitRule'] : $st->fit_rule,
        ]);

        if (array_key_exists('categoryIds', $data)) {
            $st->categories()->sync($data['categoryIds'] ?? []);
        }

        AuditService::record('size_table', $id, 'updated', $before, ['name' => $st->name], $actor->id);

        return self::formatSizeTable($st->loadCount(['categories', 'products'])->load('categories:id,name'), full: true);
    }

    public static function setStatus(string $id, string $status, User $actor): array
    {
        $st = SizeTable::findOrFail($id);

        $allowed = [ActiveStatus::Active->value, ActiveStatus::Inactive->value];
        if (! in_array($status, $allowed, true)) {
            throw DomainException::validation('Status inválido.');
        }

        $before = ['status' => $st->status?->value];
        $st->status = ActiveStatus::from($status);
        $st->save();

        AuditService::record('size_table', $id, 'status_changed', $before, ['status' => $status], $actor->id);

        return self::formatSizeTable($st->loadCount(['categories', 'products']));
    }

    public static function duplicateSizeTable(string $id, User $actor): array
    {
        $original = SizeTable::with('categories')->findOrFail($id);

        $copy = $original->replicate();
        $copy->name = $original->name.' (Cópia)';
        $copy->status = ActiveStatus::Inactive;
        $copy->save();

        if ($original->categories->isNotEmpty()) {
            $copy->categories()->sync($original->categories->pluck('id')->all());
        }

        AuditService::record('size_table', $copy->id, 'duplicated', null, ['originalId' => $id, 'name' => $copy->name], $actor->id);

        return self::formatSizeTable($copy->loadCount(['categories', 'products'])->load('categories:id,name'), full: true);
    }

    public static function deleteSizeTable(string $id, User $actor): void
    {
        $st = SizeTable::findOrFail($id);

        AuditService::record('size_table', $id, 'deleted', ['name' => $st->name], null, $actor->id);

        $st->categories()->detach();
        $st->delete();
    }

    private static function formatSizeTable(SizeTable $st, bool $full = false): array
    {
        $data = [
            'id' => $st->id,
            'name' => $st->name,
            'garmentType' => $st->garment_type?->value,
            'status' => $st->status?->value,
            'categoryCount' => $st->categories_count ?? 0,
            'productsCount' => $st->products_count ?? 0,
            'createdAt' => $st->created_at?->toISOString(),
            'updatedAt' => $st->updated_at?->toISOString(),
        ];

        if ($full) {
            $data['columns'] = $st->columns ?? [];
            $data['rows'] = $st->rows ?? [];
            $data['howToMeasure'] = $st->how_to_measure ?? [];
            $data['notes'] = $st->notes;
            $data['fitRule'] = $st->fit_rule;

            if ($st->relationLoaded('categories')) {
                $data['categoryIds'] = $st->categories->pluck('id')->all();
                $data['categories'] = $st->categories->map(fn ($c) => ['id' => $c->id, 'name' => $c->name])->values()->all();
            }
        }

        return $data;
    }
}

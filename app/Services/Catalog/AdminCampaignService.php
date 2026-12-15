<?php

namespace App\Services\Catalog;

use App\Enums\CampaignStatus;
use App\Exceptions\DomainException;
use App\Models\Campaign;
use App\Models\Collection;
use App\Models\InstitutionalPage;
use App\Models\Product;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AdminCampaignService
{
    public static function listCampaigns(array $params): LengthAwarePaginator
    {
        $q = Campaign::with('stats')
            ->orderBy('priority', 'desc')
            ->orderBy('created_at', 'desc');

        if (! empty($params['status'])) {
            $q->where('status', $params['status']);
        }

        if (! empty($params['format'])) {
            $q->where('format', $params['format']);
        }

        if (! empty($params['q'])) {
            $term = '%'.$params['q'].'%';
            $q->where('name', 'LIKE', $term);
        }

        $perPage = min(50, max(1, (int) ($params['perPage'] ?? 20)));

        return $q->paginate($perPage);
    }

    public static function getCampaign(string $id): array
    {
        return self::formatCampaign(Campaign::findOrFail($id), full: true);
    }

    public static function createCampaign(array $data, User $actor): array
    {
        $campaign = Campaign::create([
            'name' => $data['name'],
            'mode' => $data['mode'] ?? 'image',
            'format' => $data['format'] ?? 'modal',
            'status' => $data['status'] ?? CampaignStatus::Draft->value,
            'priority' => $data['priority'] ?? 0,
            'starts_at' => $data['startsAt'] ?? null,
            'ends_at' => $data['endsAt'] ?? null,
            'audiences' => $data['audiences'] ?? ['all'],
            'rules' => $data['rules'] ?? null,
            'link' => $data['link'] ?? null,
            'image' => $data['image'] ?? null,
            'content' => $data['content'] ?? null,
        ]);

        AuditService::record('campaign', $campaign->id, 'created', null, ['name' => $campaign->name], $actor->id);

        return self::formatCampaign($campaign, full: true);
    }

    public static function updateCampaign(string $id, array $data, User $actor): array
    {
        $campaign = Campaign::findOrFail($id);

        $before = ['name' => $campaign->name, 'status' => $campaign->status?->value];

        $campaign->update([
            'name' => $data['name'] ?? $campaign->name,
            'mode' => $data['mode'] ?? $campaign->mode,
            'format' => $data['format'] ?? $campaign->format,
            'status' => $data['status'] ?? $campaign->status?->value,
            'priority' => $data['priority'] ?? $campaign->priority,
            'starts_at' => array_key_exists('startsAt', $data) ? $data['startsAt'] : $campaign->starts_at,
            'ends_at' => array_key_exists('endsAt', $data) ? $data['endsAt'] : $campaign->ends_at,
            'audiences' => $data['audiences'] ?? $campaign->audiences,
            'rules' => array_key_exists('rules', $data) ? $data['rules'] : $campaign->rules,
            'link' => array_key_exists('link', $data) ? $data['link'] : $campaign->link,
            'image' => array_key_exists('image', $data) ? $data['image'] : $campaign->image,
            'content' => array_key_exists('content', $data) ? $data['content'] : $campaign->content,
        ]);

        AuditService::record('campaign', $id, 'updated', $before, ['name' => $campaign->name], $actor->id);

        return self::formatCampaign($campaign->fresh(), full: true);
    }

    public static function setStatus(string $id, string $status, User $actor): array
    {
        $campaign = Campaign::findOrFail($id);

        try {
            $statusEnum = CampaignStatus::from($status);
        } catch (\ValueError) {
            throw DomainException::validation('Status inválido.');
        }

        $before = ['status' => $campaign->status?->value];
        $campaign->status = $statusEnum;
        $campaign->save();

        AuditService::record('campaign', $id, 'status_changed', $before, ['status' => $status], $actor->id);

        return self::formatCampaign($campaign);
    }

    public static function duplicateCampaign(string $id, User $actor): array
    {
        $original = Campaign::findOrFail($id);

        $copy = $original->replicate();
        $copy->name = $original->name.' (Cópia)';
        $copy->status = CampaignStatus::Draft;
        $copy->save();

        AuditService::record('campaign', $copy->id, 'duplicated', null, ['originalId' => $id, 'name' => $copy->name], $actor->id);

        return self::formatCampaign($copy, full: true);
    }

    public static function deleteCampaign(string $id, User $actor): void
    {
        $campaign = Campaign::findOrFail($id);
        AuditService::record('campaign', $id, 'deleted', ['name' => $campaign->name], null, $actor->id);
        $campaign->stats()->delete();
        $campaign->delete();
    }

    public static function getLinkTargets(): array
    {
        $pages = InstitutionalPage::select('slug', 'title')
            ->where('status', 'published')
            ->get()
            ->map(fn ($p) => ['type' => 'page', 'target' => '/paginas/'.$p->slug, 'label' => $p->title])
            ->all();

        $products = Product::select('id', 'name', 'slug')
            ->where('status', 'active')
            ->orderBy('name')
            ->limit(100)
            ->get()
            ->map(fn ($p) => ['type' => 'product', 'target' => '/produtos/'.$p->slug, 'label' => $p->name, 'id' => $p->id, 'slug' => $p->slug])
            ->all();

        $collections = Collection::select('id', 'name', 'slug')
            ->where('status', 'active')
            ->orderBy('name')
            ->get()
            ->map(fn ($c) => ['type' => 'collection', 'target' => '/colecao/'.$c->slug, 'label' => $c->name, 'id' => $c->id, 'slug' => $c->slug])
            ->all();

        $fixed = [
            ['type' => 'route', 'target' => '/', 'label' => 'Home'],
            ['type' => 'route', 'target' => '/catalogo', 'label' => 'Catálogo'],
            ['type' => 'route', 'target' => '/entrar', 'label' => 'Login'],
        ];

        return [
            'fixed' => $fixed,
            'pages' => $pages,
            'products' => $products,
            'collections' => $collections,
        ];
    }

    private static function formatCampaign(Campaign $c, bool $full = false): array
    {
        $data = [
            'id' => $c->id,
            'name' => $c->name,
            'mode' => $c->mode,
            'format' => $c->format,
            'status' => $c->status?->value,
            'priority' => $c->priority,
            'startsAt' => $c->starts_at?->toISOString(),
            'endsAt' => $c->ends_at?->toISOString(),
            'audiences' => $c->audiences ?? [],
            'createdAt' => $c->created_at?->toISOString(),
            'updatedAt' => $c->updated_at?->toISOString(),
        ];

        if ($full) {
            $data['rules'] = $c->rules;
            $data['link'] = $c->link;
            $data['image'] = $c->image;
            $data['content'] = $c->content;
        }

        return $data;
    }
}

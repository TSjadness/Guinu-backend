<?php

namespace App\Services\Content;

use App\Enums\PageStatus;
use App\Exceptions\DomainException;
use App\Models\InstitutionalPage;
use App\Models\User;
use App\Services\AuditService;

class AdminPolicyService
{
    public const POLICY_SLUGS = ['termos-de-uso', 'politica-de-privacidade', 'trocas-e-devolucoes'];

    public static function listPolicies(): array
    {
        return InstitutionalPage::whereIn('slug', self::POLICY_SLUGS)
            ->get()
            ->map(fn ($p) => self::formatPolicy($p))
            ->values()
            ->all();
    }

    public static function getPolicy(string $key): array
    {
        self::assertValidKey($key);
        $page = InstitutionalPage::where('slug', $key)->firstOrFail();

        return self::formatPolicy($page);
    }

    public static function saveDraft(string $key, array $data, User $actor): array
    {
        self::assertValidKey($key);
        $page = InstitutionalPage::where('slug', $key)->firstOrFail();

        $page->draft_title = $data['title'];
        $page->draft_body = $data['body'];
        $page->draft_updated_at = now();
        $page->updated_at = now();
        $page->save();

        AuditService::record('policy', $key, 'draft_saved', null, ['title' => $data['title']], $actor->id);

        return self::formatPolicy($page);
    }

    public static function publish(string $key, User $actor): array
    {
        self::assertValidKey($key);
        $page = InstitutionalPage::where('slug', $key)->firstOrFail();

        if ($page->draft_title === null && $page->draft_body === null) {
            throw DomainException::businessRule('Salve um rascunho antes de publicar.');
        }

        if ($page->draft_title !== null) {
            $page->title = $page->draft_title;
        }
        if ($page->draft_body !== null) {
            $page->body = $page->draft_body;
        }

        $page->status = PageStatus::Published;
        $page->published_at = now();
        $page->draft_title = null;
        $page->draft_body = null;
        $page->draft_updated_at = null;
        $page->updated_at = now();
        $page->save();

        AuditService::record('policy', $key, 'published', null, ['status' => 'published'], $actor->id);

        return self::formatPolicy($page);
    }

    public static function unpublish(string $key, User $actor): array
    {
        self::assertValidKey($key);
        $page = InstitutionalPage::where('slug', $key)->firstOrFail();

        $page->status = PageStatus::Unpublished;
        $page->updated_at = now();
        $page->save();

        AuditService::record('policy', $key, 'unpublished', null, ['status' => 'unpublished'], $actor->id);

        return self::formatPolicy($page);
    }

    public static function delete(string $key, User $actor): void
    {
        self::assertValidKey($key);
        $page = InstitutionalPage::where('slug', $key)->firstOrFail();

        $page->status = PageStatus::Unpublished;
        $page->body = '';
        $page->draft_title = null;
        $page->draft_body = null;
        $page->draft_updated_at = null;
        $page->published_at = null;
        $page->updated_at = now();
        $page->save();

        AuditService::record('policy', $key, 'deleted', null, null, $actor->id);
    }

    private static function assertValidKey(string $key): void
    {
        if (! in_array($key, self::POLICY_SLUGS, true)) {
            throw DomainException::notFound('Política não encontrada.');
        }
    }

    private static function formatPolicy(InstitutionalPage $page): array
    {
        return [
            'slug' => $page->slug,
            'title' => $page->title,
            'body' => $page->body,
            'status' => $page->status?->value,
            'publishedAt' => $page->published_at?->toISOString(),
            'draft' => $page->draft_title !== null || $page->draft_body !== null ? [
                'title' => $page->draft_title,
                'body' => $page->draft_body,
                'updatedAt' => $page->draft_updated_at?->toISOString(),
            ] : null,
            'updatedAt' => $page->updated_at?->toISOString(),
        ];
    }
}

<?php

namespace App\Services\Content;

use App\Exceptions\DomainException;
use App\Models\InstitutionalPage;
use App\Models\Settings;
use App\Models\User;
use App\Services\AuditService;
use App\Services\Catalog\SettingsService;

class AdminContentService
{
    private const POLICY_SLUGS = ['termos-de-uso', 'politica-de-privacidade', 'trocas-e-devolucoes'];

    public static function getContent(): array
    {
        $pages = InstitutionalPage::whereNotIn('slug', self::POLICY_SLUGS)
            ->orderBy('slug')
            ->get()
            ->map(fn ($p) => self::formatPage($p))
            ->values()
            ->all();

        $settings = SettingsService::main();

        return [
            'pages' => $pages,
            'announcements' => $settings->announcements ?? [],
            'benefits' => $settings->benefits ?? [],
            'homeSections' => $settings->home_sections ?? [],
            'brandBlocks' => $settings->brand_blocks ?? [],
        ];
    }

    public static function updatePage(string $slug, array $data, User $actor): array
    {
        if (in_array($slug, self::POLICY_SLUGS, true)) {
            throw DomainException::forbidden('Use o endpoint de políticas para esta página.');
        }

        $page = InstitutionalPage::where('slug', $slug)->firstOrFail();

        $before = ['title' => $page->title, 'body' => $page->body];

        $page->title = $data['title'] ?? $page->title;
        $page->body = $data['body'] ?? $page->body;
        $page->seo_title = $data['seoTitle'] ?? $page->seo_title;
        $page->seo_description = $data['seoDescription'] ?? $page->seo_description;
        $page->updated_at = now();
        $page->save();

        AuditService::record('institutional_page', $slug, 'updated', $before, ['title' => $page->title], $actor->id);

        return self::formatPage($page);
    }

    public static function updateAnnouncements(array $announcements, User $actor): void
    {
        $settings = Settings::where('id', 'main')->firstOrFail();
        $before = ['announcements' => $settings->announcements];
        $settings->announcements = $announcements;
        $settings->save();
        SettingsService::flush();
        AuditService::record('settings', 'main', 'announcements_updated', $before, ['announcements' => $announcements], $actor->id);
    }

    public static function updateBenefits(array $benefits, User $actor): void
    {
        $settings = Settings::where('id', 'main')->firstOrFail();
        $before = ['benefits' => $settings->benefits];
        $settings->benefits = $benefits;
        $settings->save();
        SettingsService::flush();
        AuditService::record('settings', 'main', 'benefits_updated', $before, ['benefits' => $benefits], $actor->id);
    }

    public static function updateHomeSections(array $sections, User $actor): void
    {
        $settings = Settings::where('id', 'main')->firstOrFail();
        $before = ['home_sections' => $settings->home_sections];
        $settings->home_sections = $sections;
        $settings->save();
        SettingsService::flush();
        AuditService::record('settings', 'main', 'home_sections_updated', $before, ['home_sections' => $sections], $actor->id);
    }

    public static function updateBrandBlocks(array $blocks, User $actor): void
    {
        $settings = Settings::where('id', 'main')->firstOrFail();
        $before = ['brand_blocks' => $settings->brand_blocks];
        $settings->brand_blocks = $blocks;
        $settings->save();
        SettingsService::flush();
        AuditService::record('settings', 'main', 'brand_blocks_updated', $before, ['brand_blocks' => $blocks], $actor->id);
    }

    private static function formatPage(InstitutionalPage $page): array
    {
        return [
            'slug' => $page->slug,
            'title' => $page->title,
            'body' => $page->body,
            'seoTitle' => $page->seo_title,
            'seoDescription' => $page->seo_description,
            'status' => $page->status?->value,
            'updatedAt' => $page->updated_at?->toISOString(),
        ];
    }
}

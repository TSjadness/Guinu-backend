<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\PageStatus;
use App\Http\Controllers\Controller;
use App\Models\InstitutionalPage;
use Illuminate\Http\JsonResponse;

class PageController extends Controller
{
    /** Exibir página institucional pelo slug. */
    public function __invoke(string $slug): JsonResponse
    {
        $page = InstitutionalPage::where('slug', $slug)
            ->where('status', PageStatus::Published)
            ->firstOrFail();

        return response()->json(['data' => [
            'slug' => $page->slug,
            'title' => $page->title,
            'body' => $page->body,
            'seo' => [
                'title' => $page->seo_title,
                'description' => $page->seo_description,
                'ogImage' => $page->seo_og_image,
            ],
            'publishedAt' => $page->published_at?->toISOString(),
            'updatedAt' => $page->updated_at?->toISOString(),
        ]]);
    }
}

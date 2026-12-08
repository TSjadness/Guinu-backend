<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Content\AdminContentService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContentController extends Controller
{
    /** Retornar páginas institucionais e conteúdo da home. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::View);

        return response()->json(['data' => AdminContentService::getContent()]);
    }

    /** Atualizar página institucional pelo slug. */
    public function updatePage(string $slug, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::Edit);

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'max:80'],
            'body' => ['sometimes', 'required', 'min:20', 'max:20000'],
            'seoTitle' => ['nullable', 'max:70'],
            'seoDescription' => ['nullable', 'max:160'],
        ]);

        return response()->json(['data' => AdminContentService::updatePage($slug, $data, $request->user())]);
    }

    /** Atualizar anúncios do site. */
    public function updateAnnouncements(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::Edit);

        $request->validate([
            'announcements' => ['required', 'array', 'max:6'],
            'announcements.*.id' => ['nullable', 'string'],
            'announcements.*.text' => ['required', 'max:90'],
            'announcements.*.link' => ['nullable', 'max:300'],
        ]);

        AdminContentService::updateAnnouncements($request->input('announcements'), $request->user());

        return response()->json(null, 204);
    }

    /** Atualizar benefícios exibidos no site. */
    public function updateBenefits(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::Edit);

        $request->validate([
            'benefits' => ['required', 'array', 'min:1', 'max:6'],
            'benefits.*.id' => ['nullable', 'string'],
            'benefits.*.title' => ['required', 'max:40'],
            'benefits.*.text' => ['required', 'max:80'],
            'benefits.*.icon' => ['required', 'in:truck,refresh,credit-card,shield,package,store'],
        ]);

        AdminContentService::updateBenefits($request->input('benefits'), $request->user());

        return response()->json(null, 204);
    }

    /** Atualizar seções da home. */
    public function updateHomeSections(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::Edit);

        $request->validate([
            'sections' => ['required', 'array'],
            'sections.*.key' => ['required', 'string'],
            'sections.*.title' => ['required', 'max:40'],
            'sections.*.enabled' => ['required', 'boolean'],
        ]);

        AdminContentService::updateHomeSections($request->input('sections'), $request->user());

        return response()->json(null, 204);
    }

    /** Atualizar blocos de marca da home. */
    public function updateBrandBlocks(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::Edit);

        $request->validate([
            'aboutTitle' => ['nullable', 'max:80'],
            'aboutText' => ['nullable', 'max:1200'],
            'aboutImage' => ['nullable', 'string'],
            'newsletterTitle' => ['nullable', 'max:80'],
            'newsletterText' => ['nullable', 'max:200'],
        ]);

        AdminContentService::updateBrandBlocks($request->all(), $request->user());

        return response()->json(null, 204);
    }
}

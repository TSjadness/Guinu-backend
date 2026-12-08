<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Catalog\AdminBannerService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BannerController extends Controller
{
    /** Listar banners por placement e ordenação. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::View);

        return response()->json(['data' => AdminBannerService::listBanners($request->query())]);
    }

    /** Exibir detalhes de um banner. */
    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::View);

        return response()->json(['data' => AdminBannerService::getBanner($id)]);
    }

    /** Criar banner. */
    public function store(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::Create);

        $data = $request->validate([
            'placement' => ['required', 'in:hero,secondary'],
            'title' => ['required', 'string', 'max:80'],
            'subtitle' => ['nullable', 'max:160'],
            'eyebrow' => ['nullable', 'max:40'],
            'imageDesktop' => ['required', 'string'],
            'imageMobile' => ['required', 'string'],
            'imageAlt' => ['required', 'max:140'],
            'link' => ['required', 'max:300'],
            'buttonLabel' => ['nullable', 'max:30'],
            'textTone' => ['nullable', 'in:light,dark'],
            'align' => ['nullable', 'in:left,center,right'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        return response()->json(['data' => AdminBannerService::createBanner($data, $request->user())], 201);
    }

    /** Atualizar banner. */
    public function update(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::Edit);

        $data = $request->validate([
            'placement' => ['nullable', 'in:hero,secondary'],
            'title' => ['sometimes', 'required', 'max:80'],
            'subtitle' => ['nullable', 'max:160'],
            'eyebrow' => ['nullable', 'max:40'],
            'imageDesktop' => ['nullable', 'string'],
            'imageMobile' => ['nullable', 'string'],
            'imageAlt' => ['nullable', 'max:140'],
            'link' => ['nullable', 'max:300'],
            'buttonLabel' => ['nullable', 'max:30'],
            'textTone' => ['nullable', 'in:light,dark'],
            'align' => ['nullable', 'in:left,center,right'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        return response()->json(['data' => AdminBannerService::updateBanner($id, $data, $request->user())]);
    }

    /** Alterar status do banner. */
    public function setStatus(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::Edit);

        $request->validate(['status' => ['required', 'in:active,inactive']]);

        return response()->json(['data' => AdminBannerService::setStatus($id, $request->input('status'), $request->user())]);
    }

    /** Mover banner na ordenação (up/down). */
    public function move(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::Edit);

        $request->validate(['direction' => ['required', 'in:up,down']]);

        return response()->json(['data' => AdminBannerService::moveBanner($id, $request->input('direction'), $request->user())]);
    }

    /** Excluir banner. */
    public function destroy(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::Delete);

        AdminBannerService::deleteBanner($id, $request->user());

        return response()->json(null, 204);
    }
}

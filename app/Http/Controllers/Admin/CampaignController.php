<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Catalog\AdminCampaignService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CampaignController extends Controller
{
    /** Listar campanhas com filtros e paginação. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::View);

        $paginator = AdminCampaignService::listCampaigns($request->query());

        $items = $paginator->map(fn ($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'mode' => $c->mode,
            'format' => $c->format,
            'status' => $c->status?->value,
            'priority' => $c->priority,
            'startsAt' => $c->starts_at?->toISOString(),
            'endsAt' => $c->ends_at?->toISOString(),
            'audiences' => $c->audiences ?? [],
            'rules' => $c->rules,
            'link' => $c->link,
            'image' => $c->image,
            'content' => $c->content,
            'createdAt' => $c->created_at?->toISOString(),
            'updatedAt' => $c->updated_at?->toISOString(),
            'stats' => $c->stats->map(fn ($s) => [
                'device' => $s->device,
                'views' => (int) $s->views,
                'clicks' => (int) $s->clicks,
                'closes' => (int) $s->closes,
                'updatedAt' => $s->updated_at?->toISOString(),
            ])->values()->all(),
        ])->values()->all();

        return response()->json([
            'data' => $items,
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /** Exibir detalhes de uma campanha. */
    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::View);

        return response()->json(['data' => AdminCampaignService::getCampaign($id)]);
    }

    /** Criar campanha. */
    public function store(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::Create);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'mode' => ['nullable', 'in:image,builder'],
            'format' => ['nullable', 'in:modal,topbar,inline'],
            'status' => ['nullable', 'in:draft,active,inactive'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:100'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
            'audiences' => ['nullable', 'array', 'min:1'],
            'audiences.*' => ['string'],
            'rules' => ['nullable', 'array'],
            'link' => ['nullable', 'array'],
            'image' => ['nullable', 'array'],
            'content' => ['nullable', 'array'],
        ]);

        return response()->json(['data' => AdminCampaignService::createCampaign($data, $request->user())], 201);
    }

    /** Atualizar campanha. */
    public function update(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::Edit);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'mode' => ['nullable', 'in:image,builder'],
            'format' => ['nullable', 'in:modal,topbar,inline'],
            'status' => ['nullable', 'in:draft,active,inactive'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:100'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date'],
            'audiences' => ['nullable', 'array'],
            'rules' => ['nullable', 'array'],
            'link' => ['nullable', 'array'],
            'image' => ['nullable', 'array'],
            'content' => ['nullable', 'array'],
        ]);

        return response()->json(['data' => AdminCampaignService::updateCampaign($id, $data, $request->user())]);
    }

    /** Alterar status da campanha. */
    public function setStatus(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::Edit);

        $request->validate(['status' => ['required', 'in:draft,active,inactive']]);

        return response()->json(['data' => AdminCampaignService::setStatus($id, $request->input('status'), $request->user())]);
    }

    /** Duplicar campanha como rascunho. */
    public function duplicate(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::Create);

        return response()->json(['data' => AdminCampaignService::duplicateCampaign($id, $request->user())], 201);
    }

    /** Excluir campanha. */
    public function destroy(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::Delete);

        AdminCampaignService::deleteCampaign($id, $request->user());

        return response()->json(null, 204);
    }

    /** Listar destinos de link disponíveis (páginas, produtos, coleções). */
    public function linkTargets(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Banners, PermissionAction::View);

        return response()->json(['data' => AdminCampaignService::getLinkTargets()]);
    }
}

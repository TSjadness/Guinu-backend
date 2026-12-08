<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Catalog\AdminCollectionService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CollectionController extends Controller
{
    /** Listar coleções com contagem de produtos. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Collections, PermissionAction::View);

        return response()->json(['data' => AdminCollectionService::listCollections()]);
    }

    /** Exibir detalhes de uma coleção com seus produtos. */
    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Collections, PermissionAction::View);

        return response()->json(['data' => AdminCollectionService::getCollection($id)]);
    }

    /** Criar coleção. */
    public function store(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Collections, PermissionAction::Create);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'slug' => ['nullable', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['nullable', 'max:600'],
            'bannerImage' => ['nullable', 'string'],
            'bannerImageMobile' => ['nullable', 'string'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date', 'after:startsAt'],
            'sortOrder' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', 'in:active,inactive'],
            'productIds' => ['nullable', 'array'],
            'productIds.*' => ['exists:products,id'],
            'seo' => ['nullable', 'array'],
            'seo.title' => ['nullable', 'max:70'],
            'seo.description' => ['nullable', 'max:160'],
        ]);

        return response()->json(['data' => AdminCollectionService::createCollection($data, $request->user())], 201);
    }

    /** Atualizar coleção. */
    public function update(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Collections, PermissionAction::Edit);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:60'],
            'slug' => ['nullable', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['nullable', 'max:600'],
            'bannerImage' => ['nullable', 'string'],
            'bannerImageMobile' => ['nullable', 'string'],
            'startsAt' => ['nullable', 'date'],
            'endsAt' => ['nullable', 'date'],
            'sortOrder' => ['nullable', 'integer', 'min:0'],
            'status' => ['nullable', 'in:active,inactive'],
            'productIds' => ['nullable', 'array'],
            'productIds.*' => ['exists:products,id'],
            'seo' => ['nullable', 'array'],
            'seo.title' => ['nullable', 'max:70'],
            'seo.description' => ['nullable', 'max:160'],
        ]);

        return response()->json(['data' => AdminCollectionService::updateCollection($id, $data, $request->user())]);
    }

    /** Excluir coleção. */
    public function destroy(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Collections, PermissionAction::Delete);

        AdminCollectionService::deleteCollection($id, $request->user());

        return response()->json(null, 204);
    }

    /** Listar produtos disponíveis para vínculo com coleção. */
    public function productOptions(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Collections, PermissionAction::View);

        return response()->json(['data' => AdminCollectionService::listProductOptions()]);
    }
}

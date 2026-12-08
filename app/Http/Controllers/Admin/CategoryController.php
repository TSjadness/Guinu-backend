<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Catalog\AdminCategoryService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    /** Listar categorias raiz com subcategorias. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Categories, PermissionAction::View);

        return response()->json(['data' => AdminCategoryService::listCategories()]);
    }

    /** Exibir detalhes de uma categoria. */
    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Categories, PermissionAction::View);

        return response()->json(['data' => AdminCategoryService::getCategory($id)]);
    }

    /** Criar categoria. */
    public function store(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Categories, PermissionAction::Create);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'slug' => ['nullable', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['nullable', 'max:400'],
            'image' => ['nullable', 'string'],
            'bannerImage' => ['nullable', 'string'],
            'parentId' => ['nullable', 'exists:categories,id'],
            'sortOrder' => ['nullable', 'integer', 'min:0', 'max:999'],
            'status' => ['nullable', 'in:active,inactive'],
            'seo' => ['nullable', 'array'],
            'seo.title' => ['nullable', 'max:70'],
            'seo.description' => ['nullable', 'max:160'],
        ]);

        return response()->json(['data' => AdminCategoryService::createCategory($data, $request->user())], 201);
    }

    /** Atualizar categoria. */
    public function update(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Categories, PermissionAction::Edit);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:60'],
            'slug' => ['nullable', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['nullable', 'max:400'],
            'image' => ['nullable', 'string'],
            'bannerImage' => ['nullable', 'string'],
            'parentId' => ['nullable', 'exists:categories,id'],
            'sortOrder' => ['nullable', 'integer', 'min:0', 'max:999'],
            'status' => ['nullable', 'in:active,inactive'],
            'seo' => ['nullable', 'array'],
            'seo.title' => ['nullable', 'max:70'],
            'seo.description' => ['nullable', 'max:160'],
        ]);

        return response()->json(['data' => AdminCategoryService::updateCategory($id, $data, $request->user())]);
    }

    /** Excluir categoria. */
    public function destroy(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Categories, PermissionAction::Delete);

        AdminCategoryService::deleteCategory($id, $request->user());

        return response()->json(null, 204);
    }

    /** Atualizar subcategorias de uma categoria. */
    public function applySubcategories(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Categories, PermissionAction::Edit);

        $request->validate([
            'subcategoryIds' => ['required', 'array'],
            'subcategoryIds.*' => ['exists:categories,id'],
        ]);

        return response()->json(['data' => AdminCategoryService::applySubcategoryChanges(
            $id,
            $request->input('subcategoryIds'),
            $request->user(),
        )]);
    }
}

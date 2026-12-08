<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Catalog\AdminSizeTableService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SizeTableController extends Controller
{
    /** Listar tabelas de medidas. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::SizeTables, PermissionAction::View);

        return response()->json(['data' => AdminSizeTableService::listSizeTables($request->query())]);
    }

    /** Exibir tabela de medidas completa. */
    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::SizeTables, PermissionAction::View);

        return response()->json(['data' => AdminSizeTableService::getSizeTable($id)]);
    }

    /** Criar tabela de medidas. */
    public function store(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::SizeTables, PermissionAction::Create);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'garmentType' => ['nullable', 'in:top,bottom,shorts,other'],
            'status' => ['nullable', 'in:active,inactive'],
            'columns' => ['nullable', 'array', 'max:8'],
            'columns.*.key' => ['required', 'string'],
            'columns.*.label' => ['required', 'max:30'],
            'rows' => ['nullable', 'array', 'max:20'],
            'rows.*.size' => ['required', 'string'],
            'rows.*.values' => ['required', 'array'],
            'howToMeasure' => ['nullable', 'array', 'max:10'],
            'howToMeasure.*' => ['string', 'max:240'],
            'notes' => ['nullable', 'max:500'],
            'categoryIds' => ['nullable', 'array'],
            'categoryIds.*' => ['exists:categories,id'],
            'fitRule' => ['nullable', 'array'],
        ]);

        return response()->json(['data' => AdminSizeTableService::createSizeTable($data, $request->user())], 201);
    }

    /** Atualizar tabela de medidas. */
    public function update(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::SizeTables, PermissionAction::Edit);

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:80'],
            'garmentType' => ['nullable', 'in:top,bottom,shorts,other'],
            'status' => ['nullable', 'in:active,inactive'],
            'columns' => ['nullable', 'array', 'max:8'],
            'rows' => ['nullable', 'array', 'max:20'],
            'howToMeasure' => ['nullable', 'array', 'max:10'],
            'notes' => ['nullable', 'max:500'],
            'categoryIds' => ['nullable', 'array'],
            'categoryIds.*' => ['exists:categories,id'],
            'fitRule' => ['nullable', 'array'],
        ]);

        return response()->json(['data' => AdminSizeTableService::updateSizeTable($id, $data, $request->user())]);
    }

    /** Alterar status da tabela de medidas. */
    public function setStatus(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::SizeTables, PermissionAction::Edit);

        $request->validate(['status' => ['required', 'in:active,inactive']]);

        return response()->json(['data' => AdminSizeTableService::setStatus($id, $request->input('status'), $request->user())]);
    }

    /** Duplicar tabela de medidas. */
    public function duplicate(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::SizeTables, PermissionAction::Create);

        return response()->json(['data' => AdminSizeTableService::duplicateSizeTable($id, $request->user())], 201);
    }

    /** Excluir tabela de medidas. */
    public function destroy(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::SizeTables, PermissionAction::Delete);

        AdminSizeTableService::deleteSizeTable($id, $request->user());

        return response()->json(null, 204);
    }
}

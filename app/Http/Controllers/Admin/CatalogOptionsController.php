<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Catalog\AdminProductService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogOptionsController extends Controller
{
    /** Retornar opções de categorias, coleções e tabelas de medidas para o formulário. */
    public function __invoke(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Products, PermissionAction::View);

        return response()->json(['data' => AdminProductService::getCatalogOptions()]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Media\UploadService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MediaController extends Controller
{
    /** Listar imagens enviadas com paginação. */
    public function __invoke(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Products, PermissionAction::View);

        return response()->json(UploadService::listMedia($request->query()));
    }
}

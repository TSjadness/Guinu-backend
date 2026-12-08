<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Dashboard\DashboardService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** Retornar métricas e indicadores do painel administrativo. */
    public function __invoke(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Dashboard, PermissionAction::View);

        $range = (int) $request->query('range', 30);
        if (! in_array($range, [7, 30, 90], strict: true)) {
            $range = 30;
        }

        $data = DashboardService::getDashboard($range);

        return response()->json(['data' => $data]);
    }
}

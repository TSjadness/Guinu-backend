<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Finance\FinanceService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FinanceController extends Controller
{
    /** Retornar extrato financeiro com filtros de período. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Finance, PermissionAction::View);

        $range = (int) $request->query('range', 30);
        if (! in_array($range, [7, 30, 90, 365], strict: true)) {
            $range = 30;
        }

        $data = FinanceService::getFinance($range);

        return response()->json(['data' => $data]);
    }

    /** Exportar extrato financeiro em CSV. */
    public function export(Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Finance, PermissionAction::View);

        $view = $request->query('view', 'extrato');
        $range = (int) $request->query('range', 30);
        if (! in_array($range, [7, 30, 90, 365], strict: true)) {
            $range = 30;
        }

        $csv = FinanceService::exportCsv($view, $range);
        $filename = "financeiro-{$view}-{$range}d.csv";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}

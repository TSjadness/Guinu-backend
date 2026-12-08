<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AuditController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Audit, PermissionAction::View);

        $q = DB::table('audit_logs')->orderByDesc('created_at');

        if (! empty($request->query('entity'))) {
            $q->where('entity', $request->query('entity'));
        }

        if (! empty($request->query('actorId'))) {
            $q->where('actor_id', $request->query('actorId'));
        }

        if (! empty($request->query('action'))) {
            $q->where('action', $request->query('action'));
        }

        $paginator = $q->paginate(50);

        return response()->json([
            'data' => collect($paginator->items())->map(fn ($row) => [
                'id' => $row->id,
                'entity' => $row->entity,
                'entityId' => $row->entity_id,
                'action' => $row->action,
                'before' => $row->before ? json_decode($row->before, true) : null,
                'after' => $row->after ? json_decode($row->after, true) : null,
                'actorId' => $row->actor_id,
                'actorName' => $row->actor_name,
                'ip' => $row->ip,
                'createdAt' => $row->created_at,
            ])->values()->all(),
            'meta' => [
                'currentPage' => $paginator->currentPage(),
                'lastPage' => $paginator->lastPage(),
                'perPage' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Team\TeamService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TeamController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Users, PermissionAction::View);

        $members = TeamService::listTeam();

        return response()->json([
            'data' => $members->map(fn ($u) => static::formatMember($u))->values()->all(),
        ]);
    }

    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Users, PermissionAction::View);

        $member = TeamService::getMember($id);

        return response()->json(['data' => static::formatMember($member)]);
    }

    public function store(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Users, PermissionAction::Create);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'role' => ['nullable', 'string', 'in:admin,staff'],
            'permissions' => ['nullable', 'array'],
        ]);

        $member = TeamService::createMember($data);

        return response()->json(['data' => static::formatMember($member)], 201);
    }

    public function update(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Users, PermissionAction::Edit);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:160'],
            'role' => ['nullable', 'string', 'in:admin,staff'],
            'permissions' => ['nullable', 'array'],
        ]);

        $member = TeamService::updateMember($id, $data, $request->user());

        return response()->json(['data' => static::formatMember($member)]);
    }

    public function setStatus(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Users, PermissionAction::Edit);

        $request->validate(['status' => ['required', 'string', 'in:active,inactive']]);

        $member = TeamService::setStatus($id, $request->input('status'), $request->user());

        return response()->json(['data' => ['id' => $member->id, 'status' => $member->status?->value]]);
    }

    public function sendResetLink(string $id, Request $request): Response
    {
        AdminAbility::check($request->user(), PermissionModule::Users, PermissionAction::Edit);

        TeamService::sendResetLink($id);

        return response()->noContent();
    }

    private static function formatMember(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'role' => $u->role?->value,
            'status' => $u->status?->value,
            'permissions' => $u->permissions ?? [],
            'lastLoginAt' => $u->last_login_at?->toISOString(),
            'createdAt' => $u->created_at?->toISOString(),
            'isDemo' => (bool) $u->is_demo,
        ];
    }
}

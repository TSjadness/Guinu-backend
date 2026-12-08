<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Content\AdminPolicyService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PolicyController extends Controller
{
    /** Listar políticas com status de publicação. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::View);

        return response()->json(['data' => AdminPolicyService::listPolicies()]);
    }

    /** Exibir detalhes de uma política. */
    public function show(string $key, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::View);

        return response()->json(['data' => AdminPolicyService::getPolicy($key)]);
    }

    /** Salvar rascunho de uma política. */
    public function saveDraft(string $key, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::Edit);

        $data = $request->validate([
            'title' => ['required', 'max:80'],
            'body' => ['required', 'min:20', 'max:40000'],
        ]);

        return response()->json(['data' => AdminPolicyService::saveDraft($key, $data, $request->user())]);
    }

    /** Publicar rascunho de uma política. */
    public function publish(string $key, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::Edit);

        return response()->json(['data' => AdminPolicyService::publish($key, $request->user())]);
    }

    /** Despublicar uma política. */
    public function unpublish(string $key, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::Edit);

        return response()->json(['data' => AdminPolicyService::unpublish($key, $request->user())]);
    }

    /** Resetar política para o estado padrão. */
    public function destroy(string $key, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Seo, PermissionAction::Edit);

        AdminPolicyService::delete($key, $request->user());

        return response()->json(null, 204);
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminUserResource;
use App\Http\Resources\CustomerAuthResource;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class MeController extends Controller
{
    /** Retornar dados do usuário autenticado (cliente ou admin). */
    public function __invoke(Request $request): JsonResponse
    {
        $authenticatable = $request->user();

        if ($authenticatable instanceof Customer) {
            $authenticatable->load('wholesaleAccount');
            $resource = new CustomerAuthResource($authenticatable);
        } else {
            $resource = new AdminUserResource($authenticatable);
        }

        $token = $authenticatable->currentAccessToken();

        // Auth por token: id/expiração do PAT. Auth por sessão (SPA cookie): o
        // token é um TransientToken sem id/expiração — usa-se o id da sessão.
        if ($token instanceof PersonalAccessToken) {
            $sessionId = (string) $token->id;
            $expiresAt = $token->expires_at?->toISOString();
        } else {
            $sessionId = $request->hasSession() ? $request->session()->getId() : '';
            $expiresAt = null;
        }

        return response()->json([
            'data' => array_merge(
                $resource->toArray($request),
                [
                    'sessionId' => $sessionId,
                    'expiresAt' => $expiresAt,
                ],
            ),
        ]);
    }
}

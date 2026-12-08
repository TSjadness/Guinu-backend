<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuthUserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    /** Retornar dados do usuário autenticado. */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load('customer.wholesaleAccount');

        $token = $user->currentAccessToken();

        return response()->json([
            'data' => array_merge(
                (new AuthUserResource($user))->toArray($request),
                [
                    'sessionId' => (string) $token->id,
                    'expiresAt' => $token->expires_at?->toISOString(),
                ],
            ),
        ]);
    }
}

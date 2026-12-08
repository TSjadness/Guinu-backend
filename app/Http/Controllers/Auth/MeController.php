<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminUserResource;
use App\Http\Resources\CustomerAuthResource;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        return response()->json([
            'data' => array_merge(
                $resource->toArray($request),
                [
                    'sessionId' => (string) $token->id,
                    'expiresAt' => $token->expires_at?->toISOString(),
                ],
            ),
        ]);
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\AuthUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

class AdminLoginController extends Controller
{
    /** Autenticar administrador e retornar token Bearer. */
    public function __invoke(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw DomainException::unauthenticated('E-mail ou senha incorretos.');
        }

        if ($user->status->value === 'inactive') {
            throw DomainException::forbidden('Esta conta está desativada. Fale com o atendimento.');
        }

        if (! in_array($user->role, [Role::Admin, Role::Staff])) {
            throw DomainException::forbidden('Esta conta não tem acesso ao painel administrativo.');
        }

        $user->update(['last_login_at' => now()]);
        $token = $user->createToken('api');

        $user->load('customer.wholesaleAccount');

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'tokenType' => 'Bearer',
                'expiresAt' => $token->accessToken->expires_at?->toISOString(),
                'user' => new AuthUserResource($user),
            ],
        ]);
    }
}

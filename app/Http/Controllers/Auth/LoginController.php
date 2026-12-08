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

class LoginController extends Controller
{
    /** Autenticar cliente e retornar token Bearer. */
    public function __invoke(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw DomainException::unauthenticated('E-mail ou senha incorretos.');
        }

        if ($user->status->value === 'inactive') {
            throw DomainException::forbidden('Esta conta está desativada. Fale com o atendimento.');
        }

        // Store login only allows customers (and admin/staff can enter the store too per spec)
        if ($user->role === Role::Customer || $user->role === Role::Wholesaler || $user->role === Role::Admin || $user->role === Role::Staff) {
            // allowed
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

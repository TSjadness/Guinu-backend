<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\CustomerAuthResource;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class LoginController extends Controller
{
    /** Autenticar cliente e retornar token Bearer. */
    public function __invoke(LoginRequest $request): JsonResponse
    {
        $customer = Customer::where('email', $request->email)->first();

        if (! $customer || ! Hash::check($request->password, $customer->password)) {
            throw DomainException::unauthenticated('E-mail ou senha incorretos.');
        }

        if ($customer->status->value === 'inactive') {
            throw DomainException::forbidden('Esta conta está desativada. Fale com o atendimento.');
        }

        $customer->update(['last_login_at' => now()]);

        // SPA por cookie: numa requisição stateful, abre a sessão (cookie HttpOnly).
        // Auth::login já migra o id da sessão (proteção contra session fixation).
        // Requisições por token (sem sessão) seguem só com o Bearer abaixo.
        if ($request->hasSession()) {
            Auth::guard('customer')->login($customer);
        }

        $token = $customer->createToken('api');

        $customer->load('wholesaleAccount');

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'tokenType' => 'Bearer',
                'expiresAt' => $token->accessToken->expires_at?->toISOString(),
                'user' => new CustomerAuthResource($customer),
            ],
        ]);
    }
}

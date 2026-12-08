<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Models\User;
use App\Services\Team\TeamService;
use Illuminate\Http\JsonResponse;

class AdminForgotPasswordController extends Controller
{
    /** Enviar link de redefinição de senha a um usuário do painel. */
    public function __invoke(ForgotPasswordRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if ($user) {
            TeamService::dispatchResetLink($user);
        }

        // Always 202 — never reveal whether the email exists.
        return response()->json([
            'data' => ['message' => 'Se esse e-mail estiver cadastrado, você receberá um link para redefinir sua senha.'],
        ], 202);
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

class LogoutController extends Controller
{
    /** Encerrar sessão: revoga o token (auth por Bearer) e/ou a sessão (SPA cookie). */
    public function __invoke(Request $request): Response
    {
        $token = $request->user()?->currentAccessToken();

        // Auth por token: apaga o PAT. Na sessão SPA o token é um TransientToken
        // (sem persistência), então só o ramo de sessão abaixo se aplica.
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            Auth::guard('customer')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->noContent();
    }
}

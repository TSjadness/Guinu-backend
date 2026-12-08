<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Models\User;
use App\Notifications\Auth\PasswordResetNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    /** Enviar e-mail de redefinição de senha. */
    public function __invoke(ForgotPasswordRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();

        if ($user) {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->upsert(
                ['email' => $user->email, 'token' => bcrypt($token), 'created_at' => now()],
                ['email'],
            );
            $user->notify(new PasswordResetNotification($token));
        }

        // Always return 202 — never reveal if email exists
        return response()->json([
            'data' => ['message' => 'Se esse e-mail estiver cadastrado, você receberá um link para redefinir sua senha.'],
        ], 202);
    }
}

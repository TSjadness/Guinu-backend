<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Models\Customer;
use App\Notifications\Auth\PasswordResetNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ForgotPasswordController extends Controller
{
    /** Enviar e-mail de redefinição de senha ao cliente. */
    public function __invoke(ForgotPasswordRequest $request): JsonResponse
    {
        $customer = Customer::where('email', $request->email)->first();

        if ($customer) {
            $token = Str::random(64);
            DB::table('customer_password_reset_tokens')->upsert(
                ['email' => $customer->email, 'token' => bcrypt($token), 'created_at' => now()],
                ['email'],
            );
            $customer->notify(new PasswordResetNotification($token));
        }

        // Always return 202 — never reveal if email exists
        return response()->json([
            'data' => ['message' => 'Se esse e-mail estiver cadastrado, você receberá um link para redefinir sua senha.'],
        ], 202);
    }
}

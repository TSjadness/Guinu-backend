<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\Customer;
use App\Notifications\Auth\PasswordChangedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ResetPasswordController extends Controller
{
    /** Redefinir senha do cliente via token. */
    public function __invoke(ResetPasswordRequest $request): JsonResponse
    {
        $record = DB::table('customer_password_reset_tokens')
            ->where('email', $request->email)
            ->first();

        if (! $record || ! Hash::check($request->token, $record->token)) {
            throw DomainException::validation('Token inválido ou expirado.', [
                'token' => 'Token inválido ou expirado.',
            ]);
        }

        // Token expires in 60 minutes. abs() because Carbon 3 returns a signed
        // diff (negative when created_at is in the past), which would otherwise
        // make this check never match and leave tokens valid indefinitely.
        if (abs(now()->diffInMinutes($record->created_at)) > 60) {
            DB::table('customer_password_reset_tokens')->where('email', $request->email)->delete();
            throw DomainException::validation('Token inválido ou expirado.', [
                'token' => 'Token inválido ou expirado.',
            ]);
        }

        $customer = Customer::where('email', $request->email)->firstOrFail();
        $customer->update(['password' => $request->password]);

        DB::table('customer_password_reset_tokens')->where('email', $request->email)->delete();

        // Revoke all tokens (end all sessions)
        $customer->tokens()->delete();

        $customer->notify(new PasswordChangedNotification);

        return response()->json([
            'data' => ['message' => 'Senha redefinida com sucesso.'],
        ]);
    }
}

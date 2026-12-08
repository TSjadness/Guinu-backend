<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use App\Notifications\Auth\PasswordChangedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ResetPasswordController extends Controller
{
    /** Redefinir senha via token. */
    public function __invoke(ResetPasswordRequest $request): JsonResponse
    {
        $record = DB::table('password_reset_tokens')
            ->where('email', $request->email)
            ->first();

        if (! $record || ! Hash::check($request->token, $record->token)) {
            throw DomainException::validation('Token inválido ou expirado.', [
                'token' => 'Token inválido ou expirado.',
            ]);
        }

        // Token expires in 60 minutes
        if (now()->diffInMinutes($record->created_at) > 60) {
            DB::table('password_reset_tokens')->where('email', $request->email)->delete();
            throw DomainException::validation('Token inválido ou expirado.', [
                'token' => 'Token inválido ou expirado.',
            ]);
        }

        $user = User::where('email', $request->email)->firstOrFail();
        $user->update(['password' => $request->password]);

        DB::table('password_reset_tokens')->where('email', $request->email)->delete();

        // Revoke all tokens (end all sessions)
        $user->tokens()->delete();

        $user->notify(new PasswordChangedNotification);

        return response()->json([
            'data' => ['message' => 'Senha redefinida com sucesso.'],
        ]);
    }
}

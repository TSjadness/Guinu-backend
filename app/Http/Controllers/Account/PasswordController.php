<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ChangePasswordRequest;
use App\Notifications\Auth\PasswordChangedNotification;
use Illuminate\Http\Response;

class PasswordController extends Controller
{
    /** Alterar senha do cliente autenticado. */
    public function __invoke(ChangePasswordRequest $request): Response
    {
        $user = $request->user();
        $currentToken = $user->currentAccessToken();

        $user->update(['password' => $request->validated('newPassword')]);

        // Revoke all tokens except current
        $user->tokens()->where('id', '!=', $currentToken->id)->delete();

        $user->notify(new PasswordChangedNotification);

        return response()->noContent();
    }
}

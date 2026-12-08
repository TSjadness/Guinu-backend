<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminUserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AdminMeController extends Controller
{
    public function updateProfile(Request $request): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'],
            'avatar' => ['nullable', 'url', 'max:500'],
        ]);

        $user = $request->user();
        $user->update($request->only(['name', 'phone', 'avatar']));

        return response()->json(['data' => new AdminUserResource($user->fresh())]);
    }

    public function updatePreferences(Request $request): Response
    {
        $request->validate([
            'adminPrefs' => ['required', 'array'],
        ]);

        $user = $request->user();
        $existing = $user->admin_prefs ?? [];
        $user->update(['admin_prefs' => array_merge($existing, $request->input('adminPrefs'))]);

        return response()->noContent();
    }

    public function updatePassword(Request $request): Response
    {
        $request->validate([
            'currentPassword' => ['required', 'string'],
            'newPassword' => ['required', 'string', Password::min(8)],
        ]);

        $user = $request->user();

        if (! Hash::check($request->input('currentPassword'), $user->password)) {
            abort(422, 'Senha atual incorreta.');
        }

        $user->update(['password' => Hash::make($request->input('newPassword'))]);

        // Revoke all other tokens, preserve current
        $currentToken = $user->currentAccessToken();
        if ($currentToken) {
            $user->tokens()->where('id', '!=', $currentToken->id)->delete();
        }

        return response()->noContent();
    }
}

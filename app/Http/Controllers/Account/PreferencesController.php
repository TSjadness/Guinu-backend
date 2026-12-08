<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdatePreferencesRequest;
use Illuminate\Http\JsonResponse;

class PreferencesController extends Controller
{
    /** Atualizar preferências do cliente. */
    public function __invoke(UpdatePreferencesRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->customer->update([
            'marketing_opt_in' => $request->validated('marketingOptIn'),
        ]);

        return response()->json([
            'data' => ['marketingOptIn' => $user->customer->marketing_opt_in],
        ]);
    }
}

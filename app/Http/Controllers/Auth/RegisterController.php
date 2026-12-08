<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\AuthUserResource;
use App\Models\Customer;
use App\Models\User;
use App\Notifications\Auth\WelcomeNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class RegisterController extends Controller
{
    /** Registrar novo cliente. */
    public function __invoke(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        [$user, $token, $expiresAt] = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => Role::Customer,
                'status' => 'active',
                'permissions' => [],
            ]);

            Customer::create([
                'user_id' => $user->id,
                'type' => 'consumer',
                'name' => $data['name'],
                'email' => $data['email'],
                'cpf' => preg_replace('/\D/', '', $data['cpf']),
                'phone' => preg_replace('/\D/', '', $data['phone']),
                'marketing_opt_in' => (bool) ($data['marketingOptIn'] ?? false),
                'terms_accepted_at' => now(),
                'status' => 'active',
                'stats_orders_count' => 0,
                'stats_total_spent_cents' => 0,
            ]);

            $token = $user->createToken('api');
            $expiresAt = $token->accessToken->expires_at;

            return [$user, $token, $expiresAt];
        });

        $user->load('customer.wholesaleAccount');
        $user->notify(new WelcomeNotification);

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'tokenType' => 'Bearer',
                'expiresAt' => $expiresAt?->toISOString(),
                'user' => new AuthUserResource($user),
            ],
        ], 201);
    }
}

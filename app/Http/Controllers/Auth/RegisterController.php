<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\CustomerAuthResource;
use App\Models\Customer;
use App\Notifications\Auth\WelcomeNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class RegisterController extends Controller
{
    /** Registrar novo cliente. */
    public function __invoke(RegisterRequest $request): JsonResponse
    {
        $data = $request->validated();

        [$customer, $token, $expiresAt] = DB::transaction(function () use ($data) {
            // forceCreate: type/status/stats_* ficam fora do $fillable de Customer
            // (proteção mass-assignment). Valores definidos pelo servidor, não pelo cliente.
            $customer = Customer::forceCreate([
                'type' => 'consumer',
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'cpf' => preg_replace('/\D/', '', $data['cpf']),
                'phone' => preg_replace('/\D/', '', $data['phone']),
                'marketing_opt_in' => (bool) ($data['marketingOptIn'] ?? false),
                'terms_accepted_at' => now(),
                'status' => 'active',
                'stats_orders_count' => 0,
                'stats_total_spent_cents' => 0,
            ]);

            $token = $customer->createToken('api');
            $expiresAt = $token->accessToken->expires_at;

            return [$customer, $token, $expiresAt];
        });

        $customer->load('wholesaleAccount');
        $customer->notify(new WelcomeNotification);

        return response()->json([
            'data' => [
                'token' => $token->plainTextToken,
                'tokenType' => 'Bearer',
                'expiresAt' => $expiresAt?->toISOString(),
                'user' => new CustomerAuthResource($customer),
            ],
        ], 201);
    }
}

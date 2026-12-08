<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\AuthUserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /** Retornar perfil do cliente autenticado. */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load('customer.wholesaleAccount');

        return response()->json(['data' => new AuthUserResource($user)]);
    }

    /** Atualizar perfil do cliente. */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();
        $customer = $user->customer;

        $user->update(['name' => $data['name']]);

        $customerData = [
            'name' => $data['name'],
            'phone' => preg_replace('/\D/', '', $data['phone']),
        ];
        if (isset($data['cpf']) && $data['cpf'] !== null) {
            $customerData['cpf'] = preg_replace('/\D/', '', $data['cpf']);
        }
        if (array_key_exists('birthDate', $data)) {
            $customerData['birth_date'] = $data['birthDate'];
        }

        $customer->update($customerData);

        $user->load('customer.wholesaleAccount');

        return response()->json(['data' => new AuthUserResource($user)]);
    }
}

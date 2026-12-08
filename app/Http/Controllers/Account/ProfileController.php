<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Http\Resources\CustomerAuthResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /** Retornar perfil do cliente autenticado. */
    public function show(Request $request): JsonResponse
    {
        $customer = $request->user();
        $customer->load('wholesaleAccount');

        return response()->json(['data' => new CustomerAuthResource($customer)]);
    }

    /** Atualizar perfil do cliente. */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $data = $request->validated();
        $customer = $request->user();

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

        $customer->load('wholesaleAccount');

        return response()->json(['data' => new CustomerAuthResource($customer)]);
    }
}

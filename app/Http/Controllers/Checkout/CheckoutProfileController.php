<?php

namespace App\Http\Controllers\Checkout;

use App\Http\Controllers\Controller;
use App\Http\Resources\AddressResource;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckoutProfileController extends Controller
{
    /** Retornar dados do perfil para preenchimento do checkout. */
    public function __invoke(Request $request): JsonResponse
    {
        $customer = $request->user();

        if (! $customer instanceof Customer) {
            return response()->json(['data' => null]);
        }

        $customer->load('addresses');

        $defaultAddress = $customer->addresses->firstWhere('is_default', true)
            ?? $customer->addresses->first();

        return response()->json([
            'data' => [
                'name' => $customer->name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'cpf' => $customer->cpf,
                'defaultAddress' => $defaultAddress ? new AddressResource($defaultAddress) : null,
            ],
        ]);
    }
}

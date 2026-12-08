<?php

namespace App\Http\Controllers\Checkout;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailHasAccountController extends Controller
{
    /** Verificar se um e-mail já tem conta cadastrada. */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);

        $email = strtolower(trim($request->email));
        $hasAccount = Customer::where('email', $email)->exists();

        return response()->json(['data' => ['hasAccount' => $hasAccount]]);
    }
}

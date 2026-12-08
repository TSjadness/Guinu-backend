<?php

namespace App\Http\Controllers\ZipCode;

use App\Http\Controllers\Controller;
use App\Services\ZipCode\ZipCodeService;
use Illuminate\Http\JsonResponse;

class ZipCodeController extends Controller
{
    /** Consultar endereço pelo CEP. */
    public function __invoke(string $cep): JsonResponse
    {
        $digits = preg_replace('/\D/', '', $cep);

        $result = ZipCodeService::lookup($digits);

        return response()->json(['data' => $result]);
    }
}

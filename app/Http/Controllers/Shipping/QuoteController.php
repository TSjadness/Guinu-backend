<?php

namespace App\Http\Controllers\Shipping;

use App\Http\Controllers\Controller;
use App\Services\Shipping\ShippingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class QuoteController extends Controller
{
    /** Cotar frete para uma lista de itens e CEP de destino. */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'zip' => ['required', 'string'],
            'lines' => ['nullable', 'array'],
            'lines.*.variantId' => ['required', 'uuid'],
            'lines.*.qty' => ['required', 'integer', 'min:1'],
            'subtotalCents' => ['nullable', 'integer', 'min:0'],
        ]);

        $zip = preg_replace('/\D/', '', $request->input('zip'));

        $quote = ShippingService::quote(
            $zip,
            $request->input('lines', []),
            $request->integer('subtotalCents', 0),
        );

        return response()->json(['data' => $quote]);
    }
}

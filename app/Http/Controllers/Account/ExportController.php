<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Resources\AddressResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExportController extends Controller
{
    /** Exportar dados pessoais do cliente (LGPD). */
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();
        $customer = $user->customer->load('addresses', 'orders', 'reviews');

        $data = [
            'exportedAt' => now()->toISOString(),
            'profile' => [
                'name' => $customer->name,
                'email' => $user->email,
                'cpf' => $customer->cpf,
                'phone' => $customer->phone,
                'birthDate' => $customer->birth_date,
                'marketingOptIn' => $customer->marketing_opt_in,
                'createdAt' => $user->created_at?->toISOString(),
            ],
            'addresses' => AddressResource::collection($customer->addresses)->toArray($request),
            'orders' => $customer->orders->map(fn ($o) => [
                'id' => $o->id,
                'number' => $o->number,
                'status' => $o->status->value,
                'totalCents' => $o->total_cents,
                'createdAt' => $o->created_at?->toISOString(),
            ])->values(),
            'reviews' => $customer->reviews->map(fn ($r) => [
                'id' => $r->id,
                'productId' => $r->product_id,
                'rating' => $r->rating,
                'title' => $r->title,
                'createdAt' => $r->created_at?->toISOString(),
            ])->values(),
        ];

        return response()->json(['data' => $data]);
    }
}

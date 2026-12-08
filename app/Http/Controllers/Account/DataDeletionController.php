<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\DataDeletionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DataDeletionController extends Controller
{
    /** Solicitar exclusão de dados (LGPD). */
    public function store(DataDeletionRequest $request): JsonResponse
    {
        $customer = $request->user()->customer;

        if ($customer->data_deletion_requested_at) {
            throw DomainException::conflict('Já existe uma solicitação de exclusão em aberto.');
        }

        $customer->update([
            'data_deletion_requested_at' => now(),
            'data_deletion_reason' => cleanText($request->validated('reason')),
        ]);

        return response()->json([
            'data' => ['message' => 'Solicitação registrada. Você receberá uma resposta em até 15 dias.'],
        ], 201);
    }

    /** Cancelar solicitação de exclusão de dados. */
    public function destroy(Request $request): Response
    {
        $customer = $request->user()->customer;

        if (! $customer->data_deletion_requested_at) {
            throw DomainException::notFound('Nenhuma solicitação de exclusão encontrada.');
        }

        $customer->update([
            'data_deletion_requested_at' => null,
            'data_deletion_reason' => null,
        ]);

        return response()->noContent();
    }
}

<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\DomainException;
use App\Http\Controllers\Controller;
use App\Models\Email;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountEmailController extends Controller
{
    /** Listar e-mails transacionais do cliente. */
    public function index(Request $request): JsonResponse
    {
        $customerId = $request->user()->customer->id;
        $emails = Email::where('customer_id', $customerId)->orderByDesc('created_at')->get();

        return response()->json([
            'data' => $emails->map(fn ($e) => [
                'id' => $e->id,
                'kind' => $e->kind,
                'subject' => $e->subject,
                'read' => $e->read,
                'createdAt' => $e->created_at?->toISOString(),
            ])->values(),
        ]);
    }

    /** Marcar e-mail como lido. */
    public function markRead(Request $request, string $id): JsonResponse
    {
        $customerId = $request->user()->customer->id;
        $email = Email::where('id', $id)->where('customer_id', $customerId)->first();

        if (! $email) {
            throw DomainException::notFound('E-mail não encontrado.');
        }

        $email->update(['read' => true]);

        return response()->json(['data' => ['id' => $email->id, 'read' => true]]);
    }
}

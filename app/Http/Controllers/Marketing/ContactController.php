<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContactController extends Controller
{
    private const SUBJECTS = [
        'Dúvida sobre produto',
        'Pedido e entrega',
        'Trocas e devoluções',
        'Atacado',
        'Outros',
    ];

    /** Enviar formulário de contato. */
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:160'],
            'subject' => ['required', Rule::in(static::SUBJECTS)],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'orderNumber' => ['nullable', 'string', 'max:20'],
        ]);

        // In production, send email to store + ack to sender.
        // For now, accept and return 202 without storing (no contact_messages table).

        return response()->json(null, 202);
    }
}

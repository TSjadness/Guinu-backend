<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\CreateReturnRequest;
use App\Http\Requests\Account\ReplyToReturnRequest;
use App\Models\Customer;
use App\Services\Return\ReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReturnsController extends Controller
{
    /** Listar solicitações de devolução do cliente. */
    public function index(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user()->customer;

        $returns = ReturnService::listCustomerReturns($customer);

        $data = $returns->map(fn ($r) => [
            'id' => $r->id,
            'orderId' => $r->order_id,
            'orderNumber' => $r->order_number,
            'type' => $r->type->value,
            'status' => $r->status->value,
            'reason' => $r->reason,
            'details' => $r->details,
            'awaitingCustomer' => $r->awaiting_customer,
            'refundCents' => $r->refund_cents,
            'reverseShippingCode' => $r->reverse_shipping_code,
            'createdAt' => $r->created_at->toISOString(),
            'items' => $r->items->map(fn ($i) => [
                'orderItemId' => $i->order_item_id,
                'qty' => $i->qty,
            ])->all(),
            'photos' => $r->photos->map(fn ($p) => $p->src)->all(),
            'messages' => $r->messages->map(fn ($m) => [
                'id' => $m->id,
                'fromParty' => $m->from_party,
                'authorName' => $m->author_name,
                'text' => $m->text,
                'requestsInfo' => $m->requests_info,
                'at' => $m->at->toISOString(),
            ])->all(),
            'history' => $r->history->map(fn ($h) => [
                'status' => $h->status,
                'note' => $h->note,
                'actorName' => $h->actor_name,
                'at' => $h->at,
            ])->all(),
        ])->all();

        return response()->json(['data' => $data]);
    }

    /** Abrir nova solicitação de devolução. */
    public function store(CreateReturnRequest $request): JsonResponse
    {
        $returnRequest = ReturnService::requestReturn($request->validated(), $request->user());

        return response()->json([
            'data' => [
                'id' => $returnRequest->id,
                'orderId' => $returnRequest->order_id,
                'orderNumber' => $returnRequest->order_number,
                'type' => $returnRequest->type->value,
                'status' => $returnRequest->status->value,
                'reason' => $returnRequest->reason,
                'details' => $returnRequest->details,
                'createdAt' => $returnRequest->created_at->toISOString(),
            ],
        ], 201);
    }

    /** Enviar mensagem em uma solicitação de devolução. */
    public function addMessage(string $id, ReplyToReturnRequest $request): JsonResponse
    {
        $message = ReturnService::replyToReturn($id, $request->validated(), $request->user());

        return response()->json([
            'data' => [
                'id' => $message->id,
                'fromParty' => $message->from_party,
                'authorName' => $message->author_name,
                'text' => $message->text,
                'at' => $message->at->toISOString(),
            ],
        ], 201);
    }
}

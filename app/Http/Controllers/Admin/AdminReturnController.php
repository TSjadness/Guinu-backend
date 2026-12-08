<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PermissionAction;
use App\Enums\PermissionModule;
use App\Http\Controllers\Controller;
use App\Services\Return\AdminReturnService;
use App\Support\AdminAbility;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminReturnController extends Controller
{
    /** Listar solicitações de devolução com filtros. */
    public function index(Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Returns, PermissionAction::View);

        $returns = AdminReturnService::listReturns($request->query());

        return response()->json(['data' => $returns->map(fn ($r) => [
            'id' => $r->id,
            'orderId' => $r->order_id,
            'orderNumber' => $r->order_number,
            'customerId' => $r->customer_id,
            'type' => $r->type->value,
            'status' => $r->status->value,
            'reason' => $r->reason,
            'awaitingCustomer' => $r->awaiting_customer,
            'refundCents' => $r->refund_cents,
            'createdAt' => $r->created_at->toISOString(),
        ])->all()]);
    }

    /** Exibir detalhes de uma solicitação de devolução. */
    public function show(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Returns, PermissionAction::View);

        $return = AdminReturnService::getReturn($id);

        return response()->json(['data' => [
            'id' => $return->id,
            'orderId' => $return->order_id,
            'orderNumber' => $return->order_number,
            'customerId' => $return->customer_id,
            'type' => $return->type->value,
            'status' => $return->status->value,
            'reason' => $return->reason,
            'details' => $return->details,
            'awaitingCustomer' => $return->awaiting_customer,
            'refundCents' => $return->refund_cents,
            'reverseShippingCode' => $return->reverse_shipping_code,
            'replacementOrderId' => $return->replacement_order_id,
            'createdAt' => $return->created_at->toISOString(),
            'items' => $return->items->map(fn ($i) => [
                'orderItemId' => $i->order_item_id,
                'qty' => $i->qty,
                'resellable' => $i->resellable,
            ])->all(),
            'photos' => $return->photos->map(fn ($p) => $p->src)->all(),
            'messages' => $return->messages->map(fn ($m) => [
                'id' => $m->id,
                'fromParty' => $m->from_party,
                'authorName' => $m->author_name,
                'text' => $m->text,
                'requestsInfo' => $m->requests_info,
                'at' => $m->at->toISOString(),
            ])->all(),
            'history' => $return->history->map(fn ($h) => [
                'status' => $h->status,
                'note' => $h->note,
                'actorName' => $h->actor_name,
                'at' => $h->at,
            ])->all(),
        ]]);
    }

    /** Aprovar solicitação de devolução. */
    public function approve(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Returns, PermissionAction::Edit);

        $request->validate(['note' => ['nullable', 'string', 'max:300']]);

        $return = AdminReturnService::approveReturn($id, $request->user(), $request->input('note'));

        return response()->json(['data' => ['id' => $return->id, 'status' => $return->status->value]]);
    }

    /** Rejeitar solicitação de devolução. */
    public function reject(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Returns, PermissionAction::Edit);

        $request->validate(['reason' => ['required', 'string', 'min:5']]);

        $return = AdminReturnService::rejectReturn($id, $request->input('reason'), $request->user());

        return response()->json(['data' => ['id' => $return->id, 'status' => $return->status->value]]);
    }

    /** Registrar recebimento do produto devolvido. */
    public function receive(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Returns, PermissionAction::Edit);

        $request->validate([
            'resellable' => ['required', 'array'],
            'resellable.*' => ['boolean'],
        ]);

        $return = AdminReturnService::receiveReturn($id, $request->input('resellable'), $request->user());

        return response()->json(['data' => ['id' => $return->id, 'status' => $return->status->value]]);
    }

    /** Concluir processo de devolução. */
    public function complete(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Returns, PermissionAction::Edit);

        $return = AdminReturnService::completeReturn($id, $request->user());

        return response()->json(['data' => [
            'id' => $return->id,
            'status' => $return->status->value,
            'refundCents' => $return->refund_cents,
        ]]);
    }

    /** Enviar mensagem na solicitação de devolução. */
    public function sendMessage(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Returns, PermissionAction::Edit);

        $request->validate([
            'text' => ['required', 'string', 'min:1', 'max:800'],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['string', 'max:700000'],
            'requestsInfo' => ['nullable', 'boolean'],
        ]);

        $message = AdminReturnService::sendMessage(
            $id,
            $request->user(),
            $request->input('text'),
            $request->input('photos', []),
            (bool) $request->input('requestsInfo', false),
        );

        return response()->json(['data' => [
            'id' => $message->id,
            'fromParty' => $message->from_party,
            'text' => $message->text,
            'at' => $message->at->toISOString(),
        ]], 201);
    }

    /** Criar pedido de substituição para a devolução. */
    public function createReplacement(string $id, Request $request): JsonResponse
    {
        AdminAbility::check($request->user(), PermissionModule::Returns, PermissionAction::Edit);

        $order = AdminReturnService::createReplacement($id, $request->user());

        return response()->json(['data' => [
            'replacementOrderId' => $order->id,
            'replacementOrderNumber' => $order->number,
        ]], 201);
    }
}

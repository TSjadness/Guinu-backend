<?php

namespace App\Services\Return;

use App\Enums\NotificationKind;
use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Exceptions\DomainException;
use App\Models\AdminNotification;
use App\Models\Customer;
use App\Models\Order;
use App\Models\ReturnHistory;
use App\Models\ReturnItem;
use App\Models\ReturnMessage;
use App\Models\ReturnMessagePhoto;
use App\Models\ReturnPhoto;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Services\Catalog\SettingsService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ReturnService
{
    /**
     * @param  array{
     *   orderId: string,
     *   type: string,
     *   reason: string,
     *   details?: string|null,
     *   photos?: string[],
     *   items?: array<array{orderItemId: string, qty: int}>,
     * }  $data
     */
    public static function requestReturn(array $data, User $user): ReturnRequest
    {
        /** @var Customer $customer */
        $customer = $user->customer;

        $order = $customer->orders()
            ->with('items')
            ->find($data['orderId']);

        if (! $order) {
            throw DomainException::notFound('Pedido não encontrado.');
        }

        $type = ReturnType::from($data['type']);

        if ($type === ReturnType::Cancellation) {
            static::validateCancellationRequest($order);
        } else {
            static::validateReturnExchangeRequest($order, $data['items'] ?? []);
        }

        return DB::transaction(function () use ($data, $customer, $order, $type, $user) {
            $photoUrls = static::storePhotos($data['photos'] ?? [], 'returns');

            /** @var ReturnRequest $returnRequest */
            $returnRequest = ReturnRequest::create([
                'order_id' => $order->id,
                'order_number' => $order->number,
                'customer_id' => $customer->id,
                'type' => $type->value,
                'status' => ReturnStatus::Requested->value,
                'reason' => $data['reason'],
                'details' => $data['details'] ?? null,
                'awaiting_customer' => false,
                'refund_cents' => 0,
            ]);

            foreach ($photoUrls as $url) {
                ReturnPhoto::create(['return_id' => $returnRequest->id, 'src' => $url]);
            }

            if ($type !== ReturnType::Cancellation) {
                foreach ($data['items'] ?? [] as $line) {
                    ReturnItem::create([
                        'return_id' => $returnRequest->id,
                        'order_item_id' => $line['orderItemId'],
                        'qty' => $line['qty'],
                    ]);
                }
            }

            ReturnHistory::create([
                'return_id' => $returnRequest->id,
                'status' => ReturnStatus::Requested->value,
                'actor_name' => $user->name,
            ]);

            AdminNotification::firstOrCreate(
                ['dedupe_key' => "return_requested:{$returnRequest->id}"],
                [
                    'kind' => NotificationKind::ReturnRequested->value,
                    'title' => ucfirst($type->label())." — pedido #{$order->number}",
                    'message' => "Solicitação de {$user->name}: {$data['reason']}",
                    'link' => "/admin/devolucoes/{$returnRequest->id}",
                ]
            );

            return $returnRequest->load(['items', 'photos', 'messages', 'history']);
        });
    }

    public static function listCustomerReturns(Customer $customer): Collection
    {
        return ReturnRequest::where('customer_id', $customer->id)
            ->with(['items', 'photos', 'messages', 'history'])
            ->orderByDesc('created_at')
            ->get();
    }

    /**
     * @param  array{
     *   text: string,
     *   photos?: string[],
     * }  $data
     */
    public static function replyToReturn(string $returnId, array $data, User $user): ReturnMessage
    {
        /** @var Customer $customer */
        $customer = $user->customer;

        $returnRequest = ReturnRequest::where('id', $returnId)
            ->where('customer_id', $customer->id)
            ->first();

        if (! $returnRequest) {
            throw DomainException::notFound('Solicitação não encontrada.');
        }

        return DB::transaction(function () use ($data, $returnRequest, $user) {
            $photoUrls = static::storePhotos($data['photos'] ?? [], 'return-messages');

            /** @var ReturnMessage $message */
            $message = ReturnMessage::create([
                'return_id' => $returnRequest->id,
                'from_party' => 'customer',
                'author_name' => $user->name,
                'text' => $data['text'],
                'requests_info' => false,
            ]);

            foreach ($photoUrls as $url) {
                ReturnMessagePhoto::create(['message_id' => $message->id, 'src' => $url]);
            }

            if ($returnRequest->awaiting_customer) {
                $returnRequest->update(['awaiting_customer' => false]);
            }

            return $message;
        });
    }

    private static function validateCancellationRequest(Order $order): void
    {
        $cancellableStatuses = [
            OrderStatus::PaymentApproved,
            OrderStatus::InPreparation,
            OrderStatus::ReadyToShip,
        ];

        if ($order->status === OrderStatus::AwaitingPayment) {
            throw DomainException::businessRule('O pedido ainda não foi pago. Você pode cancelá-lo direto, sem solicitação.');
        }

        if (in_array($order->status, [OrderStatus::Shipped, OrderStatus::Delivered], strict: true)) {
            throw DomainException::businessRule('O pedido já foi enviado. Depois da entrega, você pode pedir a devolução.');
        }

        if (! in_array($order->status, $cancellableStatuses, strict: true)) {
            throw DomainException::businessRule('Não é possível solicitar cancelamento para este pedido.');
        }

        $existingCancellation = ReturnRequest::where('order_id', $order->id)
            ->where('type', ReturnType::Cancellation->value)
            ->where('status', '!=', ReturnStatus::Rejected->value)
            ->exists();

        if ($existingCancellation) {
            throw DomainException::conflict('Já existe um pedido de cancelamento em análise.');
        }
    }

    /** @param array<array{orderItemId: string, qty: int}> $items */
    private static function validateReturnExchangeRequest(Order $order, array $items): void
    {
        if ($order->status !== OrderStatus::Delivered) {
            throw DomainException::businessRule('Trocas e devoluções ficam disponíveis depois da entrega.');
        }

        $settings = SettingsService::returns();
        $windowDays = (int) ($settings['windowDays'] ?? 30);

        if ($order->delivered_at && now()->diffInDays($order->delivered_at) > $windowDays) {
            throw DomainException::businessRule('O prazo para trocas e devoluções expirou.');
        }

        if (empty($items)) {
            throw DomainException::validation('Selecione pelo menos um item.');
        }

        $returnableQtys = static::computeReturnableQuantities($order);
        $orderItemIds = $order->items->pluck('id')->all();

        foreach ($items as $line) {
            if (! in_array($line['orderItemId'], $orderItemIds)) {
                throw DomainException::notFound('Item do pedido não encontrado.');
            }
            $available = $returnableQtys[$line['orderItemId']] ?? 0;
            if ($line['qty'] > $available) {
                throw DomainException::validation('Quantidade solicitada excede o disponível para devolução.');
            }
        }
    }

    /** @return array<string, int> orderItemId → returnableQty */
    public static function computeReturnableQuantities(Order $order): array
    {
        $returnedCounts = DB::table('return_items')
            ->join('return_requests', 'return_requests.id', '=', 'return_items.return_id')
            ->where('return_requests.order_id', $order->id)
            ->where('return_requests.status', '!=', ReturnStatus::Rejected->value)
            ->selectRaw('return_items.order_item_id, SUM(return_items.qty) as total')
            ->groupBy('return_items.order_item_id')
            ->pluck('total', 'order_item_id')
            ->all();

        $result = [];
        foreach ($order->items as $item) {
            $result[$item->id] = max(0, $item->qty - (int) ($returnedCounts[$item->id] ?? 0));
        }

        return $result;
    }

    /** @param string[] $dataUrls */
    private static function storePhotos(array $dataUrls, string $dir): array
    {
        $urls = [];
        foreach ($dataUrls as $dataUrl) {
            if (! preg_match('/^data:image\/(\w+);base64,(.+)$/s', $dataUrl, $matches)) {
                continue;
            }
            $ext = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
            $contents = base64_decode($matches[2]);
            if ($contents === false) {
                continue;
            }
            $filename = Str::uuid().'.'.$ext;
            Storage::disk('public')->put("{$dir}/{$filename}", $contents);
            $urls[] = Storage::disk('public')->url("{$dir}/{$filename}");
        }

        return $urls;
    }
}

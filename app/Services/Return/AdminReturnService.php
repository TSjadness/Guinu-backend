<?php

namespace App\Services\Return;

use App\Enums\OrderStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Exceptions\DomainException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnHistory;
use App\Models\ReturnMessage;
use App\Models\ReturnMessagePhoto;
use App\Models\ReturnRequest;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Services\Media\UploadService;
use App\Services\Order\OrderNumberService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AdminReturnService
{
    public static function listReturns(array $filters = []): Collection
    {
        $q = ReturnRequest::with(['items', 'photos', 'history', 'order:id,customer_name', 'messages.photos'])
            ->orderByDesc('created_at');

        if (! empty($filters['status'])) {
            $q->where('status', $filters['status']);
        }

        if (! empty($filters['type'])) {
            $q->where('type', $filters['type']);
        }

        return $q->get();
    }

    public static function getReturn(string $id): ReturnRequest
    {
        $return = ReturnRequest::with([
            'items',
            'photos',
            'messages.photos',
            'history',
            'order.items',
        ])->find($id);

        if (! $return) {
            throw DomainException::notFound('Solicitação não encontrada.');
        }

        return $return;
    }

    public static function approveReturn(string $id, User $actor, ?string $note = null): ReturnRequest
    {
        $return = static::findRequested($id);

        return DB::transaction(function () use ($return, $actor, $note) {
            $reverseCode = 'RV-'.strtoupper(Str::random(10));

            $return->update([
                'status' => ReturnStatus::Approved->value,
                'reverse_shipping_code' => $reverseCode,
            ]);

            ReturnHistory::create([
                'return_id' => $return->id,
                'status' => ReturnStatus::Approved->value,
                'note' => $note,
                'actor_name' => $actor->name,
            ]);

            return $return->fresh();
        });
    }

    public static function rejectReturn(string $id, string $reason, User $actor): ReturnRequest
    {
        $return = ReturnRequest::where('id', $id)
            ->whereIn('status', [ReturnStatus::Requested->value, ReturnStatus::Approved->value])
            ->first();

        if (! $return) {
            throw DomainException::notFound('Solicitação não encontrada ou não pode ser recusada.');
        }

        if (mb_strlen($reason) < 5) {
            throw DomainException::validation('O motivo deve ter pelo menos 5 caracteres.');
        }

        return DB::transaction(function () use ($return, $reason, $actor) {
            $return->update(['status' => ReturnStatus::Rejected->value]);

            ReturnHistory::create([
                'return_id' => $return->id,
                'status' => ReturnStatus::Rejected->value,
                'note' => $reason,
                'actor_name' => $actor->name,
            ]);

            return $return->fresh();
        });
    }

    /**
     * @param  array<string, bool>  $resellable  orderItemId → bool
     */
    public static function receiveReturn(string $id, array $resellable, User $actor): ReturnRequest
    {
        $return = ReturnRequest::where('id', $id)
            ->where('status', ReturnStatus::Approved->value)
            ->with('items')
            ->first();

        if (! $return) {
            throw DomainException::notFound('Solicitação não encontrada ou não está aprovada.');
        }

        return DB::transaction(function () use ($return, $resellable, $actor) {
            foreach ($return->items as $item) {
                $isResellable = $resellable[$item->order_item_id] ?? true;
                $item->update(['resellable' => $isResellable]);
            }

            $return->update(['status' => ReturnStatus::Received->value]);

            ReturnHistory::create([
                'return_id' => $return->id,
                'status' => ReturnStatus::Received->value,
                'actor_name' => $actor->name,
            ]);

            return $return->fresh(['items']);
        });
    }

    public static function completeReturn(string $id, User $actor): ReturnRequest
    {
        $return = ReturnRequest::where('id', $id)
            ->where('status', ReturnStatus::Received->value)
            ->with(['items', 'order.items'])
            ->first();

        if (! $return) {
            throw DomainException::notFound('Solicitação não encontrada ou não está em status "Produto recebido".');
        }

        return DB::transaction(function () use ($return, $actor) {
            // Return stock for resellable items
            if ($return->type !== ReturnType::Cancellation) {
                $orderItemMap = $return->order->items->keyBy('id');
                foreach ($return->items as $item) {
                    if ($item->resellable) {
                        $orderItem = $orderItemMap[$item->order_item_id] ?? null;
                        if ($orderItem && $orderItem->variant_id) {
                            InventoryService::returnStock($return->order_id, $orderItem->variant_id, $item->qty);
                        }
                    }
                }
            }

            // For cancellations and returns: compute proportional refund
            if ($return->type !== ReturnType::Exchange) {
                $refundCents = static::estimateRefund($return);
                $return->update(['refund_cents' => $refundCents]);
            }

            // Check if all items returned → mark order as returned
            if ($return->type !== ReturnType::Cancellation) {
                $allReturned = static::checkAllItemsReturned($return->order);
                if ($allReturned) {
                    $return->order->update(['status' => 'returned']);
                }
            }

            $return->update(['status' => ReturnStatus::Completed->value]);

            ReturnHistory::create([
                'return_id' => $return->id,
                'status' => ReturnStatus::Completed->value,
                'actor_name' => $actor->name,
            ]);

            return $return->fresh();
        });
    }

    public static function sendMessage(string $id, User $actor, string $text, array $photos = [], bool $requestsInfo = false): ReturnMessage
    {
        $return = ReturnRequest::find($id);
        if (! $return) {
            throw DomainException::notFound('Solicitação não encontrada.');
        }

        return DB::transaction(function () use ($return, $actor, $text, $photos, $requestsInfo) {
            $photoUrls = static::storePhotos($photos, 'return-messages');

            $message = ReturnMessage::create([
                'return_id' => $return->id,
                'from_party' => 'store',
                'author_name' => $actor->name,
                'text' => $text,
                'requests_info' => $requestsInfo,
            ]);

            foreach ($photoUrls as $url) {
                ReturnMessagePhoto::create(['message_id' => $message->id, 'src' => $url]);
            }

            if ($requestsInfo) {
                $return->update(['awaiting_customer' => true]);
            }

            return $message;
        });
    }

    public static function createReplacement(string $id, User $actor): Order
    {
        $return = ReturnRequest::where('id', $id)
            ->where('type', ReturnType::Exchange->value)
            ->with(['order.items', 'items'])
            ->first();

        if (! $return) {
            throw DomainException::notFound('Solicitação de troca não encontrada.');
        }

        if ($return->replacement_order_id) {
            throw DomainException::conflict('Já existe um pedido de reposição para esta troca.');
        }

        return DB::transaction(function () use ($return, $actor) {
            $sourceOrder = $return->order;
            $returnItemMap = $return->items->keyBy('order_item_id');

            // forceCreate: status/customer_id/number ficam fora do $fillable de Order.
            $replacement = Order::forceCreate([
                'number' => OrderNumberService::generate(),
                'channel' => $sourceOrder->channel,
                'status' => OrderStatus::PaymentApproved->value,
                'is_exchange_replacement' => true,
                'customer_id' => $sourceOrder->customer_id,
                'customer_name' => $sourceOrder->customer_name,
                'customer_email' => $sourceOrder->customer_email,
                'ship_recipient' => $sourceOrder->ship_recipient,
                'ship_zip_code' => $sourceOrder->ship_zip_code,
                'ship_street' => $sourceOrder->ship_street,
                'ship_number' => $sourceOrder->ship_number,
                'ship_complement' => $sourceOrder->ship_complement,
                'ship_district' => $sourceOrder->ship_district,
                'ship_city' => $sourceOrder->ship_city,
                'ship_state' => $sourceOrder->ship_state,
                'shipping_method' => $sourceOrder->shipping_method,
                'shipping_deadline_days' => $sourceOrder->shipping_deadline_days,
                'idempotency_key' => 'exchange:'.$return->id,
                'subtotal_cents' => 0,
                'discount_cents' => 0,
                'payment_discount_cents' => 0,
                'shipping_cents' => 0,
                'interest_cents' => 0,
                'total_cents' => 0,
                'payment_method' => $sourceOrder->payment_method,
                'installments' => 1,
                'paid_at' => now(),
            ]);

            foreach ($sourceOrder->items as $item) {
                if (isset($returnItemMap[$item->id])) {
                    OrderItem::create([
                        'order_id' => $replacement->id,
                        'product_id' => $item->product_id,
                        'variant_id' => $item->variant_id,
                        'product_name' => $item->product_name,
                        'sku' => $item->sku,
                        'color_name' => $item->color_name,
                        'size' => $item->size,
                        'image' => $item->image,
                        'qty' => $returnItemMap[$item->id]->qty,
                        'unit_price_cents' => 0,
                        'list_price_cents' => $item->unit_price_cents,
                        'unit_cost_cents' => $item->unit_cost_cents,
                        'discount_cents' => 0,
                        'total_cents' => 0,
                    ]);
                }
            }

            $return->update(['replacement_order_id' => $replacement->id]);

            ReturnHistory::create([
                'return_id' => $return->id,
                'status' => $return->status->value,
                'note' => "Pedido de reposição #{$replacement->number} criado.",
                'actor_name' => $actor->name,
            ]);

            return $replacement;
        });
    }

    private static function findRequested(string $id): ReturnRequest
    {
        $return = ReturnRequest::where('id', $id)
            ->where('status', ReturnStatus::Requested->value)
            ->first();

        if (! $return) {
            throw DomainException::notFound('Solicitação não encontrada ou não está em análise.');
        }

        return $return;
    }

    private static function estimateRefund(ReturnRequest $return): int
    {
        if (! $return->order) {
            return 0;
        }

        $orderItemMap = $return->order->items->keyBy('id');
        $refund = 0;
        foreach ($return->items as $item) {
            $orderItem = $orderItemMap[$item->order_item_id] ?? null;
            if ($orderItem) {
                $refund += ($orderItem->total_cents / max(1, $orderItem->qty)) * $item->qty;
            }
        }

        return (int) round($refund);
    }

    private static function checkAllItemsReturned(Order $order): bool
    {
        $completedReturnQtys = DB::table('return_items')
            ->join('return_requests', 'return_requests.id', '=', 'return_items.return_id')
            ->where('return_requests.order_id', $order->id)
            ->where('return_requests.status', ReturnStatus::Completed->value)
            ->whereIn('return_requests.type', [ReturnType::Return->value, ReturnType::Exchange->value])
            ->selectRaw('return_items.order_item_id, SUM(return_items.qty) as total')
            ->groupBy('return_items.order_item_id')
            ->pluck('total', 'order_item_id')
            ->all();

        foreach ($order->items as $item) {
            $returned = $completedReturnQtys[$item->id] ?? 0;
            if ($returned < $item->qty) {
                return false;
            }
        }

        return true;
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
            $encoded = UploadService::encodeWebp($contents, $ext);
            $filename = Str::uuid().'.'.$encoded['ext'];
            Storage::disk('public')->put("{$dir}/{$filename}", $encoded['data']);
            $urls[] = Storage::disk('public')->url("{$dir}/{$filename}");
        }

        return $urls;
    }
}

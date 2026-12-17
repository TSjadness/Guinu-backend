<?php

namespace App\Services\Order;

use App\Enums\CouponUsageStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\TimelineEventType;
use App\Exceptions\DomainException;
use App\Models\AdminNotification;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderTimelineEntry;
use App\Models\Payment;
use App\Models\Product;
use App\Services\Cart\CartPricingService;
use App\Services\Catalog\SettingsService;
use App\Services\Inventory\InventoryService;
use App\Services\Payment\PaymentService;
use App\Services\Shipping\ShippingService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

class OrderService
{
    /**
     * Place an order transactionally.
     *
     * @param  array{
     *   idempotencyKey:string,
     *   lines:array,
     *   couponCode?:string|null,
     *   customer:array,
     *   address:array,
     *   shippingMethod:string,
     *   payment:array,
     *   expectedTotalCents:int,
     * }  $data
     * @return array{order:Order,payment:Payment,duplicate:bool}
     */
    public static function placeOrder(array $data, ?Customer $user = null): array
    {
        $idempotencyKey = $data['idempotencyKey'];

        // 1. Idempotency
        $existing = Order::where('idempotency_key', $idempotencyKey)->with(['items', 'payment'])->first();
        if ($existing) {
            return ['order' => $existing, 'payment' => $existing->payment, 'duplicate' => true];
        }

        // 2. Guest checkout check
        $checkoutSettings = SettingsService::checkout();
        if (! ($checkoutSettings['guestCheckout'] ?? true) && ! $user) {
            throw DomainException::unauthenticated('É necessário estar logado para finalizar a compra.');
        }

        // 3. Payment method check
        $paymentSettings = SettingsService::payments();
        $enabledMethods = $paymentSettings['enabledMethods'] ?? ['pix', 'credit_card', 'debit_card'];
        $paymentMethod = $data['payment']['method'];
        if (! in_array($paymentMethod, $enabledMethods)) {
            throw DomainException::validation('Meio de pagamento indisponível.');
        }

        // 4+5. Shipping quote + UF check (outside transaction)
        $address = $data['address'];
        $zip = preg_replace('/\D/', '', $address['zipCode']);

        // Frete grátis depende do subtotal (com desconto). Precifica uma vez sem
        // frete para obter o subtotal — mesmo passo do preview —, senão a cotação
        // (subtotal 0) nunca concede frete grátis e o total diverge (TOTAL_CHANGED).
        $couponCode = $data['couponCode'] ?? null;
        $customerKey = $user?->id ?? strtolower($data['customer']['email']);
        $preSubtotal = CartPricingService::price($data['lines'], $couponCode, 0, false, 'retail', $customerKey);
        $freeShippingSubtotal = (int) $preSubtotal['subtotalCents'] - (int) $preSubtotal['discountCents'];

        $shippingQuote = ShippingService::quote($zip, $data['lines'], $freeShippingSubtotal);

        $quotedState = strtoupper($shippingQuote['destination']['state']);
        $addressState = strtoupper($address['state']);
        if ($quotedState !== $addressState) {
            throw DomainException::validation(
                "O CEP informado é de {$quotedState}. Confira a UF do endereço.",
                ['state' => "O CEP informado é de {$quotedState}. Confira a UF do endereço."],
            );
        }

        $selectedOption = collect($shippingQuote['options'])->firstWhere('method', $data['shippingMethod']);
        if (! $selectedOption) {
            throw DomainException::validation('Forma de entrega indisponível para este CEP.');
        }

        // 6. Transaction
        $result = DB::transaction(function () use (
            $data, $user, $address, $paymentMethod, $paymentSettings,
            $selectedOption, $zip, $idempotencyKey
        ) {
            $customerData = $data['customer'];
            $couponCode = $data['couponCode'] ?? null;
            $installments = (int) ($data['payment']['installments'] ?? 1);
            $paymentContext = [
                'cardToken' => $data['payment']['cardToken'] ?? null,
                'paymentMethodId' => $data['payment']['paymentMethodId'] ?? null,
            ];

            $customerKey = $user?->id ?? strtolower($customerData['email']);

            $pricedCart = CartPricingService::price(
                rawLines: $data['lines'],
                couponCode: $couponCode,
                shippingCents: $selectedOption['priceCents'],
                freeShipping: $selectedOption['free'],
                channel: 'retail',
                customerKey: $customerKey,
            );

            // Blocking issues → OUT_OF_STOCK
            if ($pricedCart['blockingIssues']) {
                $blockingIssues = array_values(array_filter(
                    $pricedCart['issues'],
                    fn ($i) => in_array($i['type'], ['removed', 'unavailable', 'qty_reduced'])
                ));
                throw DomainException::outOfStock(
                    'Um ou mais itens da sua sacola não estão mais disponíveis.',
                    ['code' => 'CART_CHANGED', 'issues' => $blockingIssues],
                );
            }

            // Coupon error → VALIDATION
            if ($couponCode && $pricedCart['couponError']) {
                throw DomainException::validation(
                    $pricedCart['couponError'],
                    ['coupon' => $pricedCart['couponError']],
                );
            }

            // Compute total
            $totalCents = CartPricingService::computeTotal($pricedCart, $paymentMethod, $installments);
            $paymentDiscountCents = $paymentMethod === 'pix' ? $pricedCart['pixDiscountCents'] : 0;

            $interestCents = 0;
            if (in_array($paymentMethod, ['credit_card', 'debit_card']) && $installments > 1) {
                $opt = collect($pricedCart['installmentOptions'])->firstWhere('count', $installments);
                if ($opt && ! $opt['interestFree']) {
                    $interestCents = (int) $opt['totalCents'] - $pricedCart['baseTotalCents'];
                }
            }

            // Total check
            if ($totalCents !== (int) $data['expectedTotalCents']) {
                throw DomainException::businessRule(
                    'O valor total do pedido foi alterado. Por favor, revise o pedido.',
                    ['code' => 'TOTAL_CHANGED', 'totalCents' => $totalCents],
                );
            }

            // Resolve customer
            $customerId = $user?->id;

            // Order number
            $number = OrderNumberService::generate();

            // Create Order
            // forceCreate: colunas financeiras/ownership (customer_id, *_cents, status,
            // number, idempotency_key) ficam fora do $fillable. Valores calculados pelo servidor.
            $order = Order::forceCreate([
                'number' => $number,
                'channel' => 'retail',
                'status' => OrderStatus::AwaitingPayment->value,
                'customer_id' => $customerId,
                'customer_name' => $customerData['name'],
                'customer_email' => strtolower($customerData['email']),
                'customer_cpf' => preg_replace('/\D/', '', $customerData['cpf'] ?? ''),
                'customer_phone' => preg_replace('/\D/', '', $customerData['phone'] ?? ''),
                'ship_recipient' => $address['recipient'],
                'ship_zip_code' => $zip,
                'ship_street' => $address['street'],
                'ship_number' => $address['number'],
                'ship_complement' => $address['complement'] ?? null,
                'ship_district' => $address['district'],
                'ship_city' => $address['city'],
                'ship_state' => strtoupper($address['state']),
                'subtotal_cents' => $pricedCart['subtotalCents'],
                'discount_cents' => $pricedCart['discountCents'],
                'payment_discount_cents' => $paymentDiscountCents,
                'shipping_cents' => $pricedCart['shippingCents'],
                'interest_cents' => $interestCents,
                'total_cents' => $totalCents,
                'coupon_code' => $couponCode ? strtoupper(trim($couponCode)) : null,
                'shipping_method' => $data['shippingMethod'],
                'shipping_deadline_days' => $selectedOption['deadlineDays'],
                'payment_method' => $paymentMethod,
                'installments' => $installments,
                'idempotency_key' => $idempotencyKey,
            ]);

            // Pix discount rateio per line
            $pixDiscountPerLine = [];
            if ($paymentMethod === 'pix' && $pricedCart['pixDiscountCents'] > 0) {
                $lineTotals = array_column($pricedCart['lines'], 'totalCents');
                $allocations = Money::allocateProportionally($pricedCart['pixDiscountCents'], $lineTotals);
                foreach ($pricedCart['lines'] as $i => $line) {
                    $pixDiscountPerLine[$line['variantId']] = $allocations[$i] ?? 0;
                }
            }

            // Create OrderItems
            foreach ($pricedCart['lines'] as $line) {
                $lineCouponDiscount = $line['discountCents'] ?? 0;
                $linePixDiscount = $pixDiscountPerLine[$line['variantId']] ?? 0;
                $lineTotalDiscount = $lineCouponDiscount + $linePixDiscount;

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $line['productId'],
                    'variant_id' => $line['variantId'],
                    'product_name' => $line['productName'],
                    'sku' => $line['sku'],
                    'color_name' => $line['colorName'],
                    'size' => $line['size'],
                    'image' => $line['image'],
                    'qty' => $line['qty'],
                    'unit_price_cents' => $line['unitPriceCents'],
                    'list_price_cents' => $line['listPriceCents'],
                    'unit_cost_cents' => $line['costCents'],
                    'discount_cents' => $lineTotalDiscount,
                    'total_cents' => max(0, $line['totalCents'] - $lineTotalDiscount),
                ]);
            }

            // Reserve stock
            $reservationMinutes = $paymentMethod === 'pix'
                ? (int) ($paymentSettings['pixExpirationMinutes'] ?? 30)
                : (int) ($paymentSettings['cardReservationMinutes'] ?? 15);

            $expiresAt = now()->addMinutes($reservationMinutes);

            foreach ($pricedCart['lines'] as $line) {
                InventoryService::reserve($order->id, $line['variantId'], $line['qty'], $expiresAt);
            }

            // CouponUsage
            if ($couponCode && $pricedCart['coupon']) {
                $coupon = Coupon::where('code', strtoupper(trim($couponCode)))->first();
                if ($coupon) {
                    CouponUsage::create([
                        'coupon_id' => $coupon->id,
                        'code' => $coupon->code,
                        'order_id' => $order->id,
                        'customer_key' => $customerKey,
                        'discount_cents' => $pricedCart['discountCents'],
                        'status' => CouponUsageStatus::Reserved->value,
                    ]);
                }
            }

            // Timeline entry
            OrderTimelineEntry::create([
                'order_id' => $order->id,
                'type' => TimelineEventType::Created->value,
                'actor_id' => $user?->id ?? 'guest',
                'actor_name' => $customerData['name'],
                'to_status' => OrderStatus::AwaitingPayment->value,
                'message' => 'Pedido recebido.',
            ]);

            // Admin notification
            AdminNotification::create([
                'kind' => 'new_order',
                'title' => "Novo pedido #{$order->number}",
                'message' => "Pedido de {$order->customer_name} no valor de R$ ".number_format($totalCents / 100, 2, ',', '.'),
                'link' => "/admin/pedidos/{$order->id}",
                'dedupe_key' => "new_order:{$order->id}",
            ]);

            // Create payment record (pending)
            $payment = PaymentService::create($order, $paymentMethod, $installments);

            return ['order' => $order, 'payment' => $payment, 'paymentContext' => $paymentContext];
        });

        // After commit: send the payment to the gateway (Mercado Pago).
        PaymentService::process($result['payment'], $paymentMethod, $result['paymentContext']);

        $order = $result['order']->fresh(['items', 'payment']);

        return ['order' => $order, 'payment' => $order->payment, 'duplicate' => false];
    }

    /** Cancel an order and release all associated resources. */
    public static function cancelOrder(Order $order, string $reason = ''): void
    {
        if ($order->status->isFinal()) {
            throw DomainException::invalidTransition($order->status->label(), 'Cancelado');
        }

        DB::transaction(function () use ($order, $reason) {
            $wasPaid = $order->status === OrderStatus::PaymentApproved;

            // Load items
            $order->load('items');

            // Return or release stock
            foreach ($order->items as $item) {
                if (! $item->variant_id) {
                    continue;
                }
                if ($wasPaid) {
                    InventoryService::returnStock($order->id, $item->variant_id, $item->qty);
                } else {
                    InventoryService::release($order->id, $item->variant_id);
                }
            }

            if ($wasPaid) {
                static::applySaleStats($order, -1);
            }

            // Void coupon usages
            CouponUsage::where('order_id', $order->id)
                ->whereIn('status', [CouponUsageStatus::Reserved->value, CouponUsageStatus::Confirmed->value])
                ->update(['status' => CouponUsageStatus::Voided->value]);

            // Cancel pending/processing payments
            Payment::where('order_id', $order->id)
                ->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Processing->value])
                ->update(['status' => PaymentStatus::Canceled->value]);

            $fromStatus = $order->status->label();

            $order->forceFill([
                'status' => OrderStatus::Canceled->value,
                'canceled_at' => now(),
                'cancel_reason' => $reason,
            ])->save();

            OrderTimelineEntry::create([
                'order_id' => $order->id,
                'type' => TimelineEventType::StatusChanged->value,
                'actor_id' => 'system',
                'actor_name' => 'Sistema',
                'from_status' => $order->getOriginal('status'),
                'to_status' => OrderStatus::Canceled->value,
                'message' => $reason ?: 'Pedido cancelado.',
            ]);
        });
    }

    public static function applySaleStats(Order $order, int $sign): void
    {
        if ($order->customer_id) {
            $customer = Customer::find($order->customer_id);
            if ($customer) {
                $customer->stats_orders_count = max(0, $customer->stats_orders_count + $sign);
                $customer->stats_total_spent_cents = max(0, $customer->stats_total_spent_cents + ($sign * $order->total_cents));
                if ($sign > 0) {
                    $customer->stats_last_order_at = now();
                }
                $customer->save();
            }
        }

        $order->loadMissing('items');
        foreach ($order->items as $item) {
            if (! $item->product_id) {
                continue;
            }
            Product::where('id', $item->product_id)->update([
                'sold_count' => DB::raw('CASE WHEN sold_count + '.($sign * $item->qty).' < 0 THEN 0 ELSE sold_count + '.($sign * $item->qty).' END'),
                'has_sales' => true,
            ]);
        }
    }
}

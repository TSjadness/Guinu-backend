<?php

namespace App\Models;

use App\Enums\Channel;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ShippingMethod;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Order extends Model
{
    use HasFactory, HasUuids;

    /**
     * Allowlist de atribuições em massa. Colunas financeiras e de integridade
     * (customer_id, number, idempotency_key, *_cents, status, is_test, paid_at)
     * ficam de fora: são calculadas pelo servidor e gravadas só por caminhos
     * confiáveis via forceCreate/forceFill (OrderService, AdminOrderService,
     * ShipmentService, listeners de pagamento), nunca a partir de input do cliente.
     *
     * @var list<string>
     */
    protected $fillable = [
        'channel',
        'customer_name',
        'customer_email',
        'customer_cpf',
        'customer_cnpj',
        'customer_phone',
        'ship_recipient',
        'ship_zip_code',
        'ship_street',
        'ship_number',
        'ship_complement',
        'ship_district',
        'ship_city',
        'ship_state',
        'coupon_code',
        'shipping_method',
        'shipping_deadline_days',
        'payment_method',
        'installments',
        'tracking_code',
        'internal_notes',
        'cancel_reason',
        'is_exchange_replacement',
        'shipped_at',
        'delivered_at',
        'canceled_at',
    ];

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'channel' => Channel::class,
            'payment_method' => PaymentMethod::class,
            'shipping_method' => ShippingMethod::class,
            'is_test' => 'bool',
            'is_exchange_replacement' => 'bool',
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'canceled_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function timeline(): HasMany
    {
        return $this->hasMany(OrderTimelineEntry::class)->orderBy('at');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class)->latestOfMany();
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class);
    }

    public function returns(): HasMany
    {
        return $this->hasMany(ReturnRequest::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    public function couponUsage(): HasOne
    {
        return $this->hasOne(CouponUsage::class);
    }
}

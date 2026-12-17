<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use HasFactory, HasUuids;

    /**
     * Allowlist de atribuições em massa. Colunas financeiras e de estado
     * (order_id, amount_cents, fee_cents, refunded_cents, status, approved_at,
     * refunded_at, gateway_id) ficam de fora: pagamento é 100% gerenciado pelo
     * servidor/gateway via forceCreate/forceFill (PaymentService, listeners),
     * nunca a partir de input do cliente.
     *
     * @var list<string>
     */
    protected $fillable = [
        'method',
        'installments',
        'card_brand',
        'card_last4',
        'card_holder_name',
        'pix_code',
        'pix_expires_at',
        'boleto_digitable_line',
        'boleto_barcode',
        'boleto_due_at',
        'refusal_reason',
        'idempotency_key',
        'gateway_payload',
    ];

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'amount_cents' => 'int',
            'fee_cents' => 'int',
            'refunded_cents' => 'int',
            'installments' => 'int',
            'approved_at' => 'datetime',
            'refunded_at' => 'datetime',
            'pix_expires_at' => 'datetime',
            'gateway_payload' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(PaymentStatusHistory::class);
    }
}

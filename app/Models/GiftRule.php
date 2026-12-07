<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class GiftRule extends Model
{
    use HasFactory, HasUuids;

    protected $guarded = [];

    protected $table = 'gift_rules';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'status' => ActiveStatus::class,
            'min_orders' => 'int',
            'min_purchase_cents' => 'int',
            'last_dispatch_at' => 'datetime',
        ];
    }

    public function notifiedCustomers(): BelongsToMany
    {
        return $this->belongsToMany(Customer::class, 'gift_rule_notified')->withPivot('notified_at');
    }
}

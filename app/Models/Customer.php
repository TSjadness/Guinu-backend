<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use App\Enums\CustomerType;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Hidden(['password', 'remember_token'])]
class Customer extends Authenticatable
{
    /** @use HasFactory<CustomerFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable;

    protected $guarded = [];

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'type' => CustomerType::class,
            'status' => ActiveStatus::class,
            'password' => 'hashed',
            'marketing_opt_in' => 'bool',
            'is_demo' => 'bool',
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'stats_last_order_at' => 'datetime',
            'data_deletion_requested_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
        ];
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function wholesaleAccount(): HasOne
    {
        return $this->hasOne(WholesaleAccount::class);
    }

    public function savedCart(): HasOne
    {
        return $this->hasOne(SavedCart::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function returnRequests(): HasMany
    {
        return $this->hasMany(ReturnRequest::class);
    }

    public function favoriteProducts(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'customer_favorites');
    }
}

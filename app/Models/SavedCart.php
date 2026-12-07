<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SavedCart extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $table = 'saved_carts';

    protected $primaryKey = 'customer_id';

    public $incrementing = false;

    protected $keyType = 'string';

    const CREATED_AT = null;

    protected function casts(): array
    {
        return [];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SavedCartLine::class, 'customer_id', 'customer_id');
    }
}

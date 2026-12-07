<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SavedCartLine extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $table = 'saved_cart_lines';

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'qty' => 'int',
            'seen_price_cents' => 'int',
            'added_at' => 'datetime',
        ];
    }
}

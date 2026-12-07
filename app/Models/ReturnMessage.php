<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReturnMessage extends Model
{
    use HasFactory, HasUuids;

    protected $guarded = [];

    protected $table = 'return_messages';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'at' => 'datetime',
            'requests_info' => 'bool',
        ];
    }
}

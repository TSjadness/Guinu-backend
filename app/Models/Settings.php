<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Settings extends Model
{
    protected $table = 'settings';

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'store' => 'array',
            'checkout' => 'array',
            'payments' => 'array',
            'shipping' => 'array',
            'wholesale' => 'array',
            'returns' => 'array',
            'uploads' => 'array',
            'fiscal' => 'array',
            'seo' => 'array',
            'commissions' => 'array',
            'pages' => 'array',
            'announcements' => 'array',
            'benefits' => 'array',
            'home_sections' => 'array',
            'brand_blocks' => 'array',
            'email_config' => 'array',
        ];
    }
}

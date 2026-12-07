<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CampaignStat extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $table = 'campaign_stats';

    protected $primaryKey = null;

    public $incrementing = false;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'views' => 'int',
            'clicks' => 'int',
            'closes' => 'int',
            'updated_at' => 'datetime',
        ];
    }
}

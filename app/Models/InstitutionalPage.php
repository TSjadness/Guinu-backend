<?php

namespace App\Models;

use App\Enums\PageStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class InstitutionalPage extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $table = 'institutional_pages';

    protected $primaryKey = 'slug';

    public $incrementing = false;

    protected $keyType = 'string';

    const CREATED_AT = null;

    protected function casts(): array
    {
        return [
            'status' => PageStatus::class,
            'published_at' => 'datetime',
            'draft_updated_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}

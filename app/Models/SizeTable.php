<?php

namespace App\Models;

use App\Enums\ActiveStatus;
use App\Enums\GarmentType;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SizeTable extends Model
{
    use HasFactory, HasUuids;

    protected $guarded = [];

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'garment_type' => GarmentType::class,
            'columns' => 'array',
            'rows' => 'array',
            'how_to_measure' => 'array',
            'fit_rule' => 'array',
            'status' => ActiveStatus::class,
        ];
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'size_table_category');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class, 'size_table_id');
    }
}

<?php

namespace App\Models;

use App\Enums\ChannelScope;
use App\Enums\ProductStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $guarded = [];

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'status' => ProductStatus::class,
            'channel' => ChannelScope::class,
            'featured' => 'bool',
            'is_new' => 'bool',
            'has_sales' => 'bool',
            'promotion_starts_at' => 'datetime',
            'promotion_ends_at' => 'datetime',
            'published_at' => 'datetime',
            'specs' => 'array',
            'fiscal' => 'array',
            'wholesale_closed_grid' => 'array',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function sizeTable(): BelongsTo
    {
        return $this->belongsTo(SizeTable::class);
    }

    public function colors(): HasMany
    {
        return $this->hasMany(ProductColor::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order');
    }

    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(Collection::class, 'collection_product');
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function scopeVisible(Builder $q): Builder
    {
        return $q->where('status', ProductStatus::Active)
            ->where('channel', '!=', ChannelScope::Wholesale);
    }
}

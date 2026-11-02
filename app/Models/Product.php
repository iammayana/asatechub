<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class Product extends Model
{
    use HasFactory;

    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'brand',
        'model',
        'condition',
        'spec_summary',
        'specifications',
        'base_price_kobo',
        'compare_at_price_kobo',
        'cost_price_kobo',
        'is_published',
        'is_featured',
    ];

    /**
     * SENSITIVE SECURITY BOUNDARY:
     * cost_price_kobo is strictly Owner-only. It must never leak into customer,
     * sales, or guest JSON serialization.
     */
    protected $hidden = [
        'cost_price_kobo',
    ];

    protected $casts = [
        'category_id' => 'integer',
        'specifications' => 'array',
        'base_price_kobo' => 'integer',
        'compare_at_price_kobo' => 'integer',
        'cost_price_kobo' => 'integer',
        'is_published' => 'boolean',
        'is_featured' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::deleting(function (Product $product) {
            if ($product->movements()->exists()) {
                throw new LogicException("Cannot delete product '{$product->name}' (ID: {$product->id}) because historical inventory movements exist.");
            }

            if ($product->orderItems()->exists()) {
                throw new LogicException("Cannot delete product '{$product->name}' (ID: {$product->id}) because historical order items exist.");
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('display_order');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->where('is_primary', true);
    }

    public function inventory(): HasOne
    {
        return $this->hasOne(Inventory::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function getBasePriceMoneyAttribute(): Money
    {
        return Money::fromKobo($this->base_price_kobo);
    }

    public function getCompareAtPriceMoneyAttribute(): ?Money
    {
        return $this->compare_at_price_kobo !== null
            ? Money::fromKobo($this->compare_at_price_kobo)
            : null;
    }

    public function getCostPriceMoneyAttribute(): ?Money
    {
        return $this->cost_price_kobo !== null
            ? Money::fromKobo($this->cost_price_kobo)
            : null;
    }

    public function getAvailableStockAttribute(): int
    {
        return $this->inventory ? $this->inventory->available : 0;
    }

    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }
}

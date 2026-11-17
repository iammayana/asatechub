<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

class WorkshopPart extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const CATEGORY_LAPTOPS = 'laptops';
    public const CATEGORY_DESKTOPS = 'desktops';
    public const CATEGORY_PROJECTORS = 'projectors';
    public const CATEGORY_PRINTERS = 'printers';
    public const CATEGORY_ACCESSORIES = 'accessories';
    public const CATEGORY_OTHER_ICT = 'other_ict';

    public const CATEGORIES = [
        self::CATEGORY_LAPTOPS,
        self::CATEGORY_DESKTOPS,
        self::CATEGORY_PROJECTORS,
        self::CATEGORY_PRINTERS,
        self::CATEGORY_ACCESSORIES,
        self::CATEGORY_OTHER_ICT,
    ];

    protected $fillable = [
        'part_number',
        'name',
        'compatibility_notes',
        'category',
        'unit_of_measure',
        'on_hand',
        'allocated',
        'low_stock_threshold',
        'cost_price_kobo',
        'selling_price_kobo',
        'location',
        'is_active',
        'movement_version',
    ];

    protected $casts = [
        'on_hand' => 'integer',
        'allocated' => 'integer',
        'low_stock_threshold' => 'integer',
        'cost_price_kobo' => 'integer',
        'selling_price_kobo' => 'integer',
        'is_active' => 'boolean',
        'movement_version' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (WorkshopPart $part) {
            if ($part->on_hand < 0) {
                throw new InvalidArgumentException("WorkshopPart on_hand cannot be negative: {$part->on_hand}");
            }

            if ($part->allocated < 0) {
                throw new InvalidArgumentException("WorkshopPart allocated cannot be negative: {$part->allocated}");
            }

            if ($part->on_hand < $part->allocated) {
                throw new InvalidArgumentException(
                    "Invariant violation: allocated ({$part->allocated}) cannot exceed on_hand ({$part->on_hand})"
                );
            }
        });
    }

    public function movements(): HasMany
    {
        return $this->hasMany(WorkshopPartMovement::class, 'workshop_part_id');
    }

    public function jobParts(): HasMany
    {
        return $this->hasMany(ServiceJobPart::class, 'stocked_part_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ServicePartReceipt::class, 'stocked_part_id');
    }

    public function stockAlerts(): MorphMany
    {
        return $this->morphMany(StockAlert::class, 'alertable');
    }

    /**
     * Computed available inventory: on_hand - allocated.
     */
    public function getAvailableAttribute(): int
    {
        return max(0, $this->on_hand - $this->allocated);
    }

    /**
     * POL-3.3-02: Alert condition uses on_hand (not available).
     */
    public function isLowStock(): bool
    {
        return $this->on_hand <= $this->low_stock_threshold;
    }
}

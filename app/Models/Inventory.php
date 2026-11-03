<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;

class Inventory extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'on_hand',
        'reserved',
        'low_stock_threshold',
        'movement_version',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'on_hand' => 'integer',
        'reserved' => 'integer',
        'low_stock_threshold' => 'integer',
        'movement_version' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (Inventory $inventory) {
            // Strict invariant enforcement: no silent clamping
            if ($inventory->on_hand < 0) {
                throw new InvalidArgumentException("Inventory on_hand cannot be negative: {$inventory->on_hand}");
            }

            if ($inventory->reserved < 0) {
                throw new InvalidArgumentException("Inventory reserved cannot be negative: {$inventory->reserved}");
            }

            if ($inventory->on_hand < $inventory->reserved) {
                throw new InvalidArgumentException("Invariant violation: reserved ({$inventory->reserved}) cannot exceed on_hand ({$inventory->on_hand})");
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Computed available stock: on_hand - reserved.
     */
    public function getAvailableAttribute(): int
    {
        return $this->on_hand - $this->reserved;
    }

    /**
     * Atomically increments movement_version and returns the new version integer.
     */
    public function advanceVersion(): int
    {
        $this->movement_version += 1;
        $this->save();

        return (int) $this->movement_version;
    }

    /**
     * Status badge level for client-facing displays.
     * Customers only see badge labels, never exact counts.
     */
    public function getStockBadgeAttribute(): string
    {
        $available = $this->available;

        if ($available <= 0) {
            return 'out_of_stock';
        }

        if ($available <= $this->low_stock_threshold) {
            return 'low_stock';
        }

        return 'in_stock';
    }
}

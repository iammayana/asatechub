<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class StockAlert extends Model
{
    use HasFactory;

    public const STATUS_NEW = 'new';
    public const STATUS_ACKNOWLEDGED = 'acknowledged';
    public const STATUS_RESOLVED = 'resolved';

    public const STATUSES = [
        self::STATUS_NEW,
        self::STATUS_ACKNOWLEDGED,
        self::STATUS_RESOLVED,
    ];

    public const KIND_SHOP_PRODUCT = 'shop_product';
    public const KIND_STOCKED_PART = 'stocked_part';

    protected $fillable = [
        'alertable_type',
        'alertable_id',
        'kind',
        'threshold',
        'metric_at_breach',
        'status',
        'acknowledged_by_staff_id',
        'acknowledged_at',
        'resolved_by_movement_id',
        'resolved_at',
    ];

    protected $casts = [
        'alertable_id' => 'integer',
        'threshold' => 'integer',
        'metric_at_breach' => 'integer',
        'acknowledged_by_staff_id' => 'integer',
        'resolved_by_movement_id' => 'integer',
        'acknowledged_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function alertable(): MorphTo
    {
        return $this->morphTo();
    }

    public function acknowledgedByStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by_staff_id');
    }

    public function resolvedByMovement(): BelongsTo
    {
        return $this->belongsTo(InventoryMovement::class, 'resolved_by_movement_id');
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', [self::STATUS_NEW, self::STATUS_ACKNOWLEDGED]);
    }

    public function scopeResolved($query)
    {
        return $query->where('status', self::STATUS_RESOLVED);
    }

    public function scopeShopProducts($query)
    {
        return $query->where('kind', self::KIND_SHOP_PRODUCT);
    }

    public function scopeStockedParts($query)
    {
        return $query->where('kind', self::KIND_STOCKED_PART);
    }

    public function isShopProduct(): bool
    {
        return $this->kind === self::KIND_SHOP_PRODUCT;
    }

    public function isStockedPart(): bool
    {
        return $this->kind === self::KIND_STOCKED_PART;
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_NEW, self::STATUS_ACKNOWLEDGED], true);
    }

    public function isResolved(): bool
    {
        return $this->status === self::STATUS_RESOLVED;
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceJobPart extends Model
{
    use HasFactory;

    public const STATUS_NEEDED = 'needed';
    public const STATUS_ORDERED = 'ordered';
    public const STATUS_ALLOCATED = 'allocated';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_FITTED = 'fitted';
    public const STATUS_REMOVED = 'removed';

    public const STATUSES = [
        self::STATUS_NEEDED,
        self::STATUS_ORDERED,
        self::STATUS_ALLOCATED,
        self::STATUS_RECEIVED,
        self::STATUS_FITTED,
        self::STATUS_REMOVED,
    ];

    public const SOURCE_WORKSHOP_STOCK = 'workshop_stock';
    public const SOURCE_SUPPLIER_ORDER = 'supplier_order';
    public const SOURCE_RETAIL_TRANSFER = 'retail_transfer';

    public const SOURCE_TYPES = [
        self::SOURCE_WORKSHOP_STOCK,
        self::SOURCE_SUPPLIER_ORDER,
        self::SOURCE_RETAIL_TRANSFER,
    ];

    protected $fillable = [
        'service_job_id',
        'service_estimate_item_id',
        'stocked_part_id',
        'part_name',
        'spec_compatibility',
        'quantity_needed',
        'quantity_allocated',
        'quantity_received',
        'quantity_fitted',
        'quantity_returned',
        'status',
        'source_type',
        'requested_by_id',
        'requested_at',
        'customer_summary_reason',
        'supplier_name',
        'supplier_cost_kobo',
        'order_reference',
        'ordered_at',
        'ordered_by_id',
        'fitted_at',
        'fitted_by_id',
        'removal_reason',
        'removed_by_id',
        'removed_at',
    ];

    protected $casts = [
        'quantity_needed' => 'integer',
        'quantity_allocated' => 'integer',
        'quantity_received' => 'integer',
        'quantity_fitted' => 'integer',
        'quantity_returned' => 'integer',
        'supplier_cost_kobo' => 'integer',
        'requested_at' => 'datetime',
        'ordered_at' => 'datetime',
        'fitted_at' => 'datetime',
        'removed_at' => 'datetime',
    ];

    public function serviceJob(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function estimateItem(): BelongsTo
    {
        return $this->belongsTo(ServiceEstimateItem::class, 'service_estimate_item_id');
    }

    public function stockedPart(): BelongsTo
    {
        return $this->belongsTo(WorkshopPart::class, 'stocked_part_id');
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_id');
    }

    public function orderedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by_id');
    }

    public function fittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fitted_by_id');
    }

    public function removedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'removed_by_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ServicePartReceipt::class, 'service_job_part_id');
    }

    public function isNeeded(): bool
    {
        return $this->status === self::STATUS_NEEDED;
    }

    public function isOrdered(): bool
    {
        return $this->status === self::STATUS_ORDERED;
    }

    public function isAllocated(): bool
    {
        return $this->status === self::STATUS_ALLOCATED;
    }

    public function isReceived(): bool
    {
        return $this->status === self::STATUS_RECEIVED;
    }

    public function isFitted(): bool
    {
        return $this->status === self::STATUS_FITTED;
    }

    public function isRemoved(): bool
    {
        return $this->status === self::STATUS_REMOVED;
    }

    public function isReadyToFit(): bool
    {
        return in_array($this->status, [self::STATUS_ALLOCATED, self::STATUS_RECEIVED], true);
    }
}

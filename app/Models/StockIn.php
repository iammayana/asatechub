<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class StockIn extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending_approval';
    public const STATUS_PENDING_APPROVAL = self::STATUS_PENDING;
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
    ];

    protected $fillable = [
        'reference',
        'product_id',
        'quantity_received',
        'supplier_cost_kobo',
        'supplier_name',
        'delivery_reference',
        'status',
        'created_by_staff_id',
        'approved_by_staff_id',
        'approved_at',
        'notes',
    ];

    /**
     * SENSITIVE FINANCIAL SECURITY BOUNDARY:
     * Supplier cost per unit is strictly Owner-only. It must never leak into
     * Sales, Technician, or customer JSON serialization.
     */
    protected $hidden = [
        'supplier_cost_kobo',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'quantity_received' => 'integer',
        'supplier_cost_kobo' => 'integer',
        'created_by_staff_id' => 'integer',
        'approved_by_staff_id' => 'integer',
        'approved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Guard: Reviewed stock-in records (approved or rejected) cannot be deleted.
        static::deleting(function (StockIn $stockIn) {
            if ($stockIn->status !== self::STATUS_PENDING) {
                throw new LogicException(
                    "Cannot delete stock-in record '{$stockIn->reference}' (ID: {$stockIn->id}) because it has already been reviewed ({$stockIn->status}). Reviewed stock-ins are permanent audit records."
                );
            }
        });

        // Guard: Once reviewed (approved or rejected), record fields cannot be modified.
        static::updating(function (StockIn $stockIn) {
            $originalStatus = $stockIn->getOriginal('status');
            if ($originalStatus === self::STATUS_APPROVED || $originalStatus === self::STATUS_REJECTED) {
                throw new LogicException(
                    "Cannot modify stock-in record '{$stockIn->reference}' (ID: {$stockIn->id}) because it has already been reviewed ({$originalStatus})."
                );
            }
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function createdByStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_staff_id');
    }

    public function approvedByStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_staff_id');
    }

    public function getSupplierCostMoneyAttribute(): ?Money
    {
        return $this->supplier_cost_kobo !== null
            ? Money::fromKobo($this->supplier_cost_kobo)
            : null;
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }
}

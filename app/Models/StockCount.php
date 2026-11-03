<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class StockCount extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SUBMITTED,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
    ];

    protected $fillable = [
        'count_reference',
        'status',
        'created_by_staff_id',
        'submitted_at',
        'reviewed_by_staff_id',
        'reviewed_at',
        'review_notes',
    ];

    protected $casts = [
        'created_by_staff_id' => 'integer',
        'reviewed_by_staff_id' => 'integer',
        'submitted_at' => 'datetime',
        'reviewed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Immutable audit record protection: Only unsubmitted drafts can be discarded.
        static::deleting(function (StockCount $count) {
            if ($count->status !== self::STATUS_DRAFT) {
                throw new LogicException(
                    "Cannot delete stock count '{$count->count_reference}' (ID: {$count->id}) because it is in '{$count->status}' status. Submitted and reviewed physical counts are permanent audit evidence."
                );
            }
        });

        // Once approved or rejected by Owner, session cannot be mutated.
        static::updating(function (StockCount $count) {
            $originalStatus = $count->getOriginal('status');
            if ($originalStatus === self::STATUS_APPROVED || $originalStatus === self::STATUS_REJECTED) {
                throw new LogicException(
                    "Cannot modify stock count session '{$count->count_reference}' because it has already been reviewed ({$originalStatus})."
                );
            }
        });
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockCountItem::class);
    }

    public function createdByStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_staff_id');
    }

    public function reviewedByStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_staff_id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isSubmitted(): bool
    {
        return $this->status === self::STATUS_SUBMITTED;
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

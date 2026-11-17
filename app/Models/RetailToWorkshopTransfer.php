<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RetailToWorkshopTransfer extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending_owner_approval';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_REVERSED = 'reversed';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_REVERSED,
    ];

    protected $fillable = [
        'reference',
        'product_id',
        'workshop_part_id',
        'service_job_id',
        'service_job_part_id',
        'quantity',
        'product_cost_kobo',
        'status',
        'initiated_by_id',
        'approved_by_id',
        'approved_at',
        'rejection_reason',
        'notes',
        'reversal_reference',
        'reversed_at',
        'reversed_by_id',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'product_cost_kobo' => 'integer',
        'approved_at' => 'datetime',
        'reversed_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function workshopPart(): BelongsTo
    {
        return $this->belongsTo(WorkshopPart::class, 'workshop_part_id');
    }

    public function serviceJob(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function serviceJobPart(): BelongsTo
    {
        return $this->belongsTo(ServiceJobPart::class, 'service_job_part_id');
    }

    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by_id');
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

    public function isReversed(): bool
    {
        return $this->status === self::STATUS_REVERSED;
    }
}

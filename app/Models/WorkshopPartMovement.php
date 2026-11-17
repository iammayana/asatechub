<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class WorkshopPartMovement extends Model
{
    use HasFactory;

    public $timestamps = false;

    public const TYPE_RESTOCK = 'restock';
    public const TYPE_TRANSFER_FROM_RETAIL = 'transfer_from_retail';
    public const TYPE_JOB_ALLOCATION = 'job_allocation';
    public const TYPE_JOB_DEALLOCATION = 'job_deallocation';
    public const TYPE_JOB_FITTED = 'job_fitted';
    public const TYPE_DAMAGED_WRITEOFF = 'damaged_writeoff';
    public const TYPE_COUNT_ADJUSTMENT = 'count_adjustment';

    public const TYPES = [
        self::TYPE_RESTOCK,
        self::TYPE_TRANSFER_FROM_RETAIL,
        self::TYPE_JOB_ALLOCATION,
        self::TYPE_JOB_DEALLOCATION,
        self::TYPE_JOB_FITTED,
        self::TYPE_DAMAGED_WRITEOFF,
        self::TYPE_COUNT_ADJUSTMENT,
    ];

    protected $fillable = [
        'workshop_part_id',
        'movement_type',
        'movement_version',
        'delta_on_hand',
        'delta_allocated',
        'before_on_hand',
        'after_on_hand',
        'before_allocated',
        'after_allocated',
        'reason',
        'reference_id',
        'staff_id',
        'service_job_id',
        'notes',
        'created_at',
    ];

    protected $casts = [
        'movement_version' => 'integer',
        'delta_on_hand' => 'integer',
        'delta_allocated' => 'integer',
        'before_on_hand' => 'integer',
        'after_on_hand' => 'integer',
        'before_allocated' => 'integer',
        'after_allocated' => 'integer',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (WorkshopPartMovement $movement) {
            if (empty($movement->movement_version) || (int) $movement->movement_version <= 0) {
                throw new LogicException(
                    "WorkshopPartMovement requires an explicit positive movement_version allocated within the locked inventory transaction."
                );
            }
        });
    }

    public function workshopPart(): BelongsTo
    {
        return $this->belongsTo(WorkshopPart::class, 'workshop_part_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function serviceJob(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }
}

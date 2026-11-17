<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ServiceJob extends Model
{
    use HasFactory;
    use SoftDeletes;

    // Supported hardware categories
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

    // Service types
    public const TYPE_REPAIR = 'repair';
    public const TYPE_MAINTENANCE = 'maintenance';
    public const TYPE_TROUBLESHOOTING = 'troubleshooting';
    public const TYPE_SOFTWARE_SETUP = 'software_setup';

    public const SERVICE_TYPES = [
        self::TYPE_REPAIR,
        self::TYPE_MAINTENANCE,
        self::TYPE_TROUBLESHOOTING,
        self::TYPE_SOFTWARE_SETUP,
    ];

    // Operational lifecycle statuses
    public const STATUS_BOOKED = 'booked';
    public const STATUS_RECEIVED = 'received';
    public const STATUS_DIAGNOSING = 'diagnosing';
    public const STATUS_ESTIMATE_SENT = 'estimate_sent';
    public const STATUS_IN_REPAIR = 'in_repair';
    public const STATUS_AWAITING_PARTS = 'awaiting_parts';
    public const STATUS_READY = 'ready';
    public const STATUS_AWAITING_COLLECTION = 'awaiting_collection';
    public const STATUS_COLLECTED = 'collected';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_AWAITING_DIAGNOSIS_FEE_PAYMENT = 'awaiting_diagnosis_fee_payment';

    public const STATUSES = [
        self::STATUS_BOOKED,
        self::STATUS_RECEIVED,
        self::STATUS_DIAGNOSING,
        self::STATUS_ESTIMATE_SENT,
        self::STATUS_IN_REPAIR,
        self::STATUS_AWAITING_PARTS,
        self::STATUS_READY,
        self::STATUS_AWAITING_COLLECTION,
        self::STATUS_COLLECTED,
        self::STATUS_COMPLETED,
        self::STATUS_CANCELLED,
        self::STATUS_DECLINED,
        self::STATUS_AWAITING_DIAGNOSIS_FEE_PAYMENT,
    ];

    // Priority levels
    public const PRIORITY_STANDARD = 'standard';
    public const PRIORITY_URGENT = 'urgent';

    protected $fillable = [
        'reference',
        'customer_id',
        'customer_name',
        'customer_email',
        'customer_phone',
        'category',
        'device_brand',
        'device_model',
        'serial_number',
        'service_type',
        'reported_fault',
        'accessories_included',
        'status',
        'priority',
        'assigned_technician_id',
        'assigned_at',
        'device_passcode_provided',
        'diagnostic_notes',
        'cancellation_reason',
    ];

    protected $casts = [
        'assigned_at' => 'datetime',
        'device_passcode_provided' => 'boolean',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function assignedTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_technician_id');
    }

    public function intake(): HasOne
    {
        return $this->hasOne(ServiceIntake::class, 'service_job_id');
    }

    public function diagnosis(): HasOne
    {
        return $this->hasOne(ServiceJobDiagnosis::class, 'service_job_id');
    }

    public function estimates(): HasMany
    {
        return $this->hasMany(ServiceEstimate::class, 'service_job_id')->orderBy('version', 'asc');
    }

    public function currentEstimate(): HasOne
    {
        return $this->hasOne(ServiceEstimate::class, 'service_job_id')->latestOfMany('version');
    }

    public function feeAssessments(): HasMany
    {
        return $this->hasMany(ServiceFeeAssessment::class, 'service_job_id')->orderBy('id', 'asc');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ServiceJobStatusHistory::class, 'service_job_id')->orderBy('id', 'asc');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(ServiceJobPart::class, 'service_job_id')->orderBy('id', 'asc');
    }

    public function partMovements(): HasMany
    {
        return $this->hasMany(WorkshopPartMovement::class, 'service_job_id')->orderBy('id', 'asc');
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(RetailToWorkshopTransfer::class, 'service_job_id')->orderBy('id', 'asc');
    }

    public function isAwaitingParts(): bool
    {
        return $this->status === self::STATUS_AWAITING_PARTS;
    }

    public function isInRepair(): bool
    {
        return $this->status === self::STATUS_IN_REPAIR;
    }

    /**
     * Check if job has required parts still pending fulfillment (needed or ordered).
     */
    public function hasUnsatisfiedParts(): bool
    {
        return $this->parts()
            ->whereIn('status', [ServiceJobPart::STATUS_NEEDED, ServiceJobPart::STATUS_ORDERED])
            ->exists();
    }

    /**
     * Check if all non-removed required parts are ready (allocated, received, or fitted).
     */
    public function areAllRequiredPartsReady(): bool
    {
        $nonRemovedCount = $this->parts()
            ->where('status', '!=', ServiceJobPart::STATUS_REMOVED)
            ->count();

        if ($nonRemovedCount === 0) {
            return true;
        }

        $readyCount = $this->parts()
            ->whereIn('status', [
                ServiceJobPart::STATUS_ALLOCATED,
                ServiceJobPart::STATUS_RECEIVED,
                ServiceJobPart::STATUS_FITTED,
            ])
            ->count();

        return $readyCount === $nonRemovedCount;
    }

    public function scopeForTechnician(Builder $query, int $technicianId): Builder
    {
        return $query->where('assigned_technician_id', $technicianId);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNotIn('status', [self::STATUS_COMPLETED, self::STATUS_CANCELLED]);
    }

    public function scopeByStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }
}

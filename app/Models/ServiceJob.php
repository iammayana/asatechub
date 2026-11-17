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

    // Financial settlement statuses
    public const SETTLEMENT_UNPAID = 'unpaid';
    public const SETTLEMENT_PARTIALLY_PAID = 'partially_paid';
    public const SETTLEMENT_FULLY_PAID = 'fully_paid';
    public const SETTLEMENT_FULLY_PAID_WITH_EXCESS = 'fully_paid_with_excess';

    // Payment evidence review statuses
    public const EVIDENCE_NONE = 'none';
    public const EVIDENCE_SUBMITTED = 'submitted';
    public const EVIDENCE_APPROVED = 'approved';
    public const EVIDENCE_REJECTED = 'rejected';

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
        'paid_amount_kobo',
        'financial_settlement_status',
        'evidence_review_status',
        'priority',
        'assigned_technician_id',
        'assigned_at',
        'device_passcode_provided',
        'diagnostic_notes',
        'cancellation_reason',
        'has_collection_hold',
        'collection_hold_reason',
        'collection_hold_placed_at',
        'collection_hold_placed_by_id',
    ];

    protected $casts = [
        'paid_amount_kobo' => 'integer',
        'assigned_at' => 'datetime',
        'device_passcode_provided' => 'boolean',
        'has_collection_hold' => 'boolean',
        'collection_hold_placed_at' => 'datetime',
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

    public function payments(): HasMany
    {
        return $this->hasMany(ServicePayment::class, 'service_job_id')->orderBy('id', 'asc');
    }

    public function verifiedPayments(): HasMany
    {
        return $this->hasMany(ServicePayment::class, 'service_job_id')
            ->where('status', ServicePayment::STATUS_VERIFIED)
            ->orderBy('id', 'asc');
    }

    public function paymentEvidence(): HasMany
    {
        return $this->hasMany(ServicePaymentEvidence::class, 'service_job_id')->orderBy('id', 'desc');
    }

    public function latestPaymentEvidence(): HasOne
    {
        return $this->hasOne(ServicePaymentEvidence::class, 'service_job_id')->where('is_latest', true);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(ServiceReceipt::class, 'service_job_id')->orderBy('id', 'asc');
    }

    public function latestReceipt(): HasOne
    {
        return $this->hasOne(ServiceReceipt::class, 'service_job_id')
            ->where('status', ServiceReceipt::STATUS_ISSUED)
            ->latestOfMany();
    }

    public function paymentEvents(): HasMany
    {
        return $this->hasMany(ServicePaymentEvent::class, 'service_job_id')->orderBy('id', 'asc');
    }

    public function collectionCodes(): HasMany
    {
        return $this->hasMany(ServiceCollectionCode::class, 'service_job_id')->orderBy('id', 'desc');
    }

    public function activeCollectionCode(): HasOne
    {
        return $this->hasOne(ServiceCollectionCode::class, 'service_job_id')
            ->where('status', ServiceCollectionCode::STATUS_ACTIVE)
            ->latestOfMany();
    }

    public function handovers(): HasMany
    {
        return $this->hasMany(ServiceHandover::class, 'service_job_id')->orderBy('id', 'desc');
    }

    public function latestHandover(): HasOne
    {
        return $this->hasOne(ServiceHandover::class, 'service_job_id')->latestOfMany();
    }

    public function warranties(): HasMany
    {
        return $this->hasMany(ServiceWarranty::class, 'service_job_id')->orderBy('id', 'desc');
    }

    public function latestWarranty(): HasOne
    {
        return $this->hasOne(ServiceWarranty::class, 'service_job_id')->latestOfMany();
    }

    public function canBeHandedOver(): bool
    {
        return $this->status === self::STATUS_AWAITING_COLLECTION
            && $this->isFullyPaid()
            && $this->outstandingBalanceKobo() === 0
            && !$this->has_collection_hold
            && $this->receipts()->where('status', ServiceReceipt::STATUS_ISSUED)->exists();
    }

    public function hasActiveCollectionHold(): bool
    {
        return (bool) $this->has_collection_hold;
    }

    /**
     * Total approved repair invoice liability in kobo.
     */
    public function approvedEstimateTotalKobo(): int
    {
        $estimate = $this->currentEstimate;
        if (!$estimate || $estimate->status !== ServiceEstimate::STATUS_APPROVED) {
            // Also check latest estimate if approved
            $approved = $this->estimates()->where('status', ServiceEstimate::STATUS_APPROVED)->latest('version')->first();
            return $approved ? (int) $approved->total_payable_kobo : 0;
        }

        return (int) $estimate->total_payable_kobo;
    }

    /**
     * Cumulative applied verified payments in kobo.
     */
    public function totalAppliedPaymentsKobo(): int
    {
        return (int) $this->payments()
            ->where('status', ServicePayment::STATUS_VERIFIED)
            ->sum('amount_applied_kobo');
    }

    /**
     * Outstanding unpaid repair liability in kobo.
     */
    public function outstandingBalanceKobo(): int
    {
        return max(0, $this->approvedEstimateTotalKobo() - $this->totalAppliedPaymentsKobo());
    }

    /**
     * Total confirmed unallocated excess customer credit in kobo.
     */
    public function totalExcessLiabilityKobo(): int
    {
        return (int) $this->payments()
            ->where('status', ServicePayment::STATUS_VERIFIED)
            ->where('excess_status', '!=', ServicePayment::EXCESS_NONE)
            ->where('excess_status', '!=', ServicePayment::EXCESS_CANCELLED)
            ->sum('excess_amount_kobo');
    }

    /**
     * Check if job is fully settled financially.
     */
    public function isFullyPaid(): bool
    {
        return in_array($this->financial_settlement_status, [
            self::SETTLEMENT_FULLY_PAID,
            self::SETTLEMENT_FULLY_PAID_WITH_EXCESS,
        ], true);
    }

    /**
     * Recalculate settlement status based on cumulative verified applied payments.
     */
    public function recalculateSettlementStatus(): void
    {
        $payable = $this->approvedEstimateTotalKobo();
        $applied = $this->totalAppliedPaymentsKobo();
        $this->paid_amount_kobo = $applied;

        if ($payable === 0 && $applied === 0) {
            $this->financial_settlement_status = self::SETTLEMENT_UNPAID;
        } elseif ($applied >= $payable && $payable > 0) {
            $hasExcess = $this->payments()
                ->where('status', ServicePayment::STATUS_VERIFIED)
                ->where('excess_amount_kobo', '>', 0)
                ->exists();

            $this->financial_settlement_status = $hasExcess
                ? self::SETTLEMENT_FULLY_PAID_WITH_EXCESS
                : self::SETTLEMENT_FULLY_PAID;
        } elseif ($applied > 0) {
            $this->financial_settlement_status = self::SETTLEMENT_PARTIALLY_PAID;
        } else {
            $this->financial_settlement_status = self::SETTLEMENT_UNPAID;
        }

        $this->save();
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

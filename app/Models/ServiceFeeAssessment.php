<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceFeeAssessment extends Model
{
    use HasFactory;

    public const TYPE_DIAGNOSTIC_FEE_DECLINED = 'diagnostic_fee_declined';
    public const TYPE_UNREPAIRABLE_EXCEPTION_FEE = 'unrepairable_exception_fee';
    public const TYPE_INSPECTION_FEE = 'inspection_fee';

    public const STATUS_ASSESSED = 'assessed';
    public const STATUS_PAID = 'paid';
    public const STATUS_WAIVED = 'waived';
    public const STATUS_NO_CHARGE = 'no_charge';

    public const STATUSES = [
        self::STATUS_ASSESSED,
        self::STATUS_PAID,
        self::STATUS_WAIVED,
        self::STATUS_NO_CHARGE,
    ];

    protected $fillable = [
        'service_job_id',
        'fee_type',
        'amount_kobo',
        'status',
        'exceptional_consent_proven',
        'consent_terms_snapshot',
        'waived_by_id',
        'waived_at',
        'waiver_reason',
        'paid_at',
        'payment_reference',
    ];

    protected $casts = [
        'amount_kobo' => 'integer',
        'exceptional_consent_proven' => 'boolean',
        'waived_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function serviceJob(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function waivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waived_by_id');
    }

    public function isAssessed(): bool
    {
        return $this->status === self::STATUS_ASSESSED;
    }

    public function isWaived(): bool
    {
        return $this->status === self::STATUS_WAIVED;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isNoCharge(): bool
    {
        return $this->status === self::STATUS_NO_CHARGE;
    }
}

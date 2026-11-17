<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class ServicePayment extends Model
{
    use HasFactory;

    public const STATUS_VERIFIED = 'verified';
    public const STATUS_REVERSED = 'reversed';

    public const EXCESS_NONE = 'none';
    public const EXCESS_PENDING_OWNER_REVIEW = 'pending_owner_review';
    public const EXCESS_REFUND_APPROVED = 'refund_approved';
    public const EXCESS_REFUND_COMPLETED = 'refund_completed';
    public const EXCESS_CREDITED_TO_ACCOUNT = 'credited_to_account';
    public const EXCESS_CANCELLED = 'cancelled';

    protected $fillable = [
        'service_job_id',
        'payment_evidence_id',
        'staff_id',
        'receiving_bank_name',
        'receiving_account_number',
        'bank_transaction_id',
        'claim_identifier',
        'amount_verified_kobo',
        'amount_applied_kobo',
        'excess_amount_kobo',
        'excess_reference',
        'excess_status',
        'refund_completed_at',
        'refund_tx_id',
        'refund_notes',
        'staff_attestation',
        'staff_note',
        'status',
        'reversed_at',
        'reversed_by_id',
        'reversal_reason',
        'verified_at',
    ];

    protected $casts = [
        'service_job_id' => 'integer',
        'payment_evidence_id' => 'integer',
        'staff_id' => 'integer',
        'amount_verified_kobo' => 'integer',
        'amount_applied_kobo' => 'integer',
        'excess_amount_kobo' => 'integer',
        'staff_attestation' => 'boolean',
        'verified_at' => 'datetime',
        'reversed_at' => 'datetime',
        'reversed_by_id' => 'integer',
        'refund_completed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new LogicException('Service payment records are permanent financial audits and cannot be deleted.');
        });
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(ServicePaymentEvidence::class, 'payment_evidence_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by_id');
    }

    public function receipt(): HasOne
    {
        return $this->hasOne(ServiceReceipt::class, 'service_payment_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(ServicePaymentEvent::class, 'service_payment_id');
    }

    public function getAmountVerifiedMoneyAttribute(): Money
    {
        return Money::fromKobo($this->amount_verified_kobo);
    }

    public function getAmountAppliedMoneyAttribute(): Money
    {
        return Money::fromKobo($this->amount_applied_kobo);
    }

    public function getExcessAmountMoneyAttribute(): Money
    {
        return Money::fromKobo($this->excess_amount_kobo);
    }
}

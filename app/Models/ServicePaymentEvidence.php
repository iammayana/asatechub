<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/**
 * Customer-uploaded payment proof model (Private Storage).
 */
class ServicePaymentEvidence extends Model
{
    use HasFactory;

    protected $table = 'service_payment_evidence';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'service_job_id',
        'file_path',
        'file_name',
        'file_size_bytes',
        'mime_type',
        'transfer_reference',
        'amount_declared_kobo',
        'customer_notes',
        'review_status',
        'rejection_reason',
        'staff_rejection_note',
        'reviewed_by_id',
        'reviewed_at',
        'is_latest',
    ];

    protected $casts = [
        'service_job_id' => 'integer',
        'amount_declared_kobo' => 'integer',
        'file_size_bytes' => 'integer',
        'is_latest' => 'boolean',
        'reviewed_by_id' => 'integer',
        'reviewed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new LogicException('Service payment evidence records are permanent financial audits and cannot be deleted.');
        });
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function payment(): HasOne
    {
        return $this->hasOne(ServicePayment::class, 'payment_evidence_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }

    public function getAmountDeclaredMoneyAttribute(): ?Money
    {
        return $this->amount_declared_kobo !== null ? Money::fromKobo($this->amount_declared_kobo) : null;
    }
}

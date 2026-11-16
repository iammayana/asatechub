<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceEstimate extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_SENT = 'sent';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_DECLINED = 'declined';
    public const STATUS_SUPERSEDED = 'superseded';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SENT,
        self::STATUS_APPROVED,
        self::STATUS_DECLINED,
        self::STATUS_SUPERSEDED,
    ];

    public const TYPE_INITIAL = 'initial';
    public const TYPE_SUPPLEMENTARY = 'supplementary';

    public const TYPES = [
        self::TYPE_INITIAL,
        self::TYPE_SUPPLEMENTARY,
    ];

    protected $fillable = [
        'service_job_id',
        'created_by_id',
        'version',
        'estimate_type',
        'parts_subtotal_kobo',
        'labour_subtotal_kobo',
        'absorbed_diagnosis_fee_kobo',
        'total_payable_kobo',
        'status',
        'valid_until',
        'notes_to_customer',
        'decision_token_hash',
        'decision_token_expires_at',
        'decision_consumed_at',
        'sent_at',
        'sent_by_id',
        'customer_decision_at',
        'decision_ip_address',
        'decision_user_agent',
        'customer_decline_reason',
    ];

    protected $casts = [
        'version' => 'integer',
        'parts_subtotal_kobo' => 'integer',
        'labour_subtotal_kobo' => 'integer',
        'absorbed_diagnosis_fee_kobo' => 'integer',
        'total_payable_kobo' => 'integer',
        'valid_until' => 'date',
        'decision_token_expires_at' => 'datetime',
        'decision_consumed_at' => 'datetime',
        'sent_at' => 'datetime',
        'customer_decision_at' => 'datetime',
    ];

    public function serviceJob(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ServiceEstimateItem::class, 'service_estimate_id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isSent(): bool
    {
        return $this->status === self::STATUS_SENT;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isDeclined(): bool
    {
        return $this->status === self::STATUS_DECLINED;
    }

    public function isDecided(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_DECLINED], true)
            || $this->decision_consumed_at !== null;
    }

    public function isExpired(): bool
    {
        if ($this->decision_token_expires_at !== null && now()->greaterThan($this->decision_token_expires_at)) {
            return true;
        }

        if ($this->valid_until !== null && now()->startOfDay()->greaterThan($this->valid_until)) {
            return true;
        }

        return false;
    }
}

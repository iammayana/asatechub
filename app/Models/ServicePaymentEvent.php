<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ServicePaymentEvent extends Model
{
    use HasFactory;

    public $timestamps = false;

    public const TYPE_EVIDENCE_SUBMITTED = 'evidence_submitted';
    public const TYPE_EVIDENCE_APPROVED = 'evidence_approved';
    public const TYPE_EVIDENCE_REJECTED = 'evidence_rejected';
    public const TYPE_PAYMENT_VERIFIED = 'payment_verified';
    public const TYPE_PAYMENT_REVERSED = 'payment_reversed';
    public const TYPE_EXCESS_REFUND_APPROVED = 'excess_refund_approved';
    public const TYPE_EXCESS_REFUND_COMPLETED = 'excess_refund_completed';
    public const TYPE_RECEIPT_ISSUED = 'receipt_issued';
    public const TYPE_RECEIPT_VOIDED = 'receipt_voided';

    protected $fillable = [
        'service_job_id',
        'service_payment_id',
        'event_type',
        'actor_id',
        'actor_role',
        'details',
        'created_at',
    ];

    protected $casts = [
        'service_job_id' => 'integer',
        'service_payment_id' => 'integer',
        'actor_id' => 'integer',
        'details' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Service payment events are immutable append-only audit records and cannot be updated.');
        });

        static::deleting(function () {
            throw new LogicException('Service payment events are permanent financial audit records and cannot be deleted.');
        });
    }

    public static function record(
        int $serviceJobId,
        string $eventType,
        ?int $actorId,
        string $actorRole,
        array $details,
        ?int $servicePaymentId = null
    ): self {
        return self::create([
            'service_job_id' => $serviceJobId,
            'service_payment_id' => $servicePaymentId,
            'event_type' => $eventType,
            'actor_id' => $actorId,
            'actor_role' => $actorRole,
            'details' => $details,
            'created_at' => now(),
        ]);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(ServicePayment::class, 'service_payment_id');
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class OrderNotification extends Model
{
    use HasFactory;

    // Notification Event Types
    public const TYPE_ORDER_PLACED = 'order_placed';
    public const TYPE_EVIDENCE_SUBMITTED = 'evidence_submitted';
    public const TYPE_EVIDENCE_REJECTED = 'evidence_rejected';
    public const TYPE_PAYMENT_VERIFIED = 'payment_verified';
    public const TYPE_ORDER_EXPIRED = 'order_expired';
    public const TYPE_ORDER_CANCELLED = 'order_cancelled';
    public const TYPE_CANCELLATION_REQUESTED = 'cancellation_requested';
    public const TYPE_ORDER_SHIPPED = 'order_shipped';
    public const TYPE_ORDER_DELAYED = 'order_delayed';
    public const TYPE_ORDER_DELIVERED = 'order_delivered';
    public const TYPE_DELIVERY_FAILED_ATTEMPT = 'delivery_failed_attempt';
    public const TYPE_DELIVERY_PROBLEM_REPORTED = 'delivery_problem_reported';
    public const TYPE_DELIVERY_PROBLEM_TRIAGED = 'delivery_problem_triaged';

    // Status Lifecycle (Durable Outbox State Machine)
    public const STATUS_PENDING = 'pending';                   // Persisted in DB within business transaction
    public const STATUS_QUEUED = 'queued';                     // Transaction committed, job dispatched to queue
    public const STATUS_PROCESSING = 'processing';             // Worker leased record; prevents duplicate processing
    public const STATUS_SENT = 'sent';                         // Mail transport accepted message
    public const STATUS_FAILED_RETRYABLE = 'failed_retryable'; // Transient error; waiting for retry backoff
    public const STATUS_FAILED_TERMINAL = 'failed_terminal';   // Retry budget exhausted (P1 invariant)

    // Legacy status aliases for backwards compatibility
    public const STATUS_FAILED = 'failed_terminal';

    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_IN_APP = 'in_app';

    // Maximum retry attempts before marking terminal failure
    public const MAX_RETRIES = 3;

    // Lease timeout for processing claims in minutes
    public const CLAIM_TIMEOUT_MINUTES = 10;

    protected $fillable = [
        'order_id',
        'notification_type',
        'channel',
        'recipient_role',
        'recipient_email',
        'status',
        'idempotency_key',
        'attempts',
        'claimed_at',
        'claimed_by',
        'last_error',
        'sent_at',
        'metadata',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'claimed_at' => 'datetime',
        'attempts' => 'integer',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        // Deletion Protection: Notification records are audit evidence and must never be deleted.
        static::deleting(function (OrderNotification $notification) {
            throw new LogicException('Notification outbox records are permanent audit evidence and cannot be deleted.');
        });
    }

    /**
     * The order linked to this notification.
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * Scope for recoverable notifications:
     * - 'pending' or 'queued' for longer than the recovery threshold
     * - 'failed_retryable' with attempts < MAX_RETRIES
     * - 'processing' with an expired claim lease (worker crashed)
     */
    public function scopeNeedsRecovery($query, int $staleMinutes = 5)
    {
        $cutoff = now()->subMinutes($staleMinutes);
        $claimCutoff = now()->subMinutes(self::CLAIM_TIMEOUT_MINUTES);

        return $query->where(function ($q) use ($cutoff, $claimCutoff) {
            $q->whereIn('status', [self::STATUS_PENDING, self::STATUS_QUEUED])
                ->where('created_at', '<=', $cutoff)
              ->orWhere(function ($q2) {
                  $q2->where('status', self::STATUS_FAILED_RETRYABLE)
                      ->where('attempts', '<', self::MAX_RETRIES);
              })
              ->orWhere(function ($q3) use ($claimCutoff) {
                  $q3->where('status', self::STATUS_PROCESSING)
                      ->where('claimed_at', '<=', $claimCutoff);
              });
        });
    }
}

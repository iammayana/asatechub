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

class Order extends Model
{
    use HasFactory;

    // Payment statuses
    public const PAYMENT_AWAITING_PAYMENT = 'awaiting_payment';
    public const PAYMENT_VERIFICATION_PENDING = 'verification_pending';
    public const PAYMENT_PAID = 'paid';
    public const PAYMENT_EXPIRED = 'expired';
    public const PAYMENT_REFUNDED = 'refunded';
    public const PAYMENT_PARTIALLY_REFUNDED = 'partially_refunded';

    // Evidence review statuses
    public const EVIDENCE_NONE = 'none';
    public const EVIDENCE_PENDING = 'pending';
    public const EVIDENCE_APPROVED = 'approved';
    public const EVIDENCE_REJECTED = 'rejected';

    // Fulfilment statuses
    public const FULFILMENT_AWAITING_PAYMENT = 'awaiting_payment';
    public const FULFILMENT_PROCESSING = 'processing';
    public const FULFILMENT_PICKING = 'picking';
    public const FULFILMENT_PACKED = 'packed';
    public const FULFILMENT_READY = 'ready';
    public const FULFILMENT_READY_FOR_COLLECTION = 'ready_for_collection';
    public const FULFILMENT_SHIPPED = 'shipped';
    public const FULFILMENT_DELIVERED = 'delivered';
    public const FULFILMENT_COLLECTED = 'collected';
    public const FULFILMENT_CANCELLED = 'cancelled';

    // Stock reservation statuses
    public const STOCK_RESERVED = 'reserved';
    public const STOCK_RELEASED = 'released';
    public const STOCK_DEDUCTED = 'deducted';

    protected $fillable = [
        'reference',
        'user_id',
        'idempotency_key',
        'idempotency_scope',
        'payload_checksum',
        'guest_token_hash',
        'customer_name',
        'customer_email',
        'customer_phone',
        'fulfilment_type',
        'delivery_address',
        'delivery_city',
        'delivery_state',
        'subtotal_kobo',
        'delivery_fee_kobo',
        'total_amount_kobo',
        'receiving_bank_name',
        'receiving_account_name',
        'receiving_account_number',
        'payment_status',
        'evidence_review_status',
        'fulfilment_status',
        'stock_reservation_status',
        'is_delayed',
        'delay_reason',
        'delay_new_eta',
        'promised_eta',
        'delay_customer_message',
        'delayed_at',
        'delay_resolved_at',
        'cancellation_requested',
        'cancellation_request_reason',
        'cancellation_requested_at',
        'collection_verification_method',
        'collection_code',
        'courier_name',
        'courier_tracking_reference',
        'expires_at',
        'paid_at',
        'dispatched_at',
        'ready_for_collection_at',
        'failed_attempts_count',
        'delivered_at',
        'received_by_name',
        'customer_confirmed_receipt_at',
        'collected_at',
        'cancelled_at',
        'cancellation_reason',
        'internal_notes',
        'fulfilment_cycle',
        'redelivery_count',
    ];

    /**
     * SENSITIVE SECURITY BOUNDARIES:
     * Never serialize guest token hashes, idempotency keys, checksums,
     * or staff internal notes to customer JSON responses.
     */
    protected $hidden = [
        'guest_token_hash',
        'idempotency_key',
        'idempotency_scope',
        'payload_checksum',
        'internal_notes',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'subtotal_kobo' => 'integer',
        'delivery_fee_kobo' => 'integer',
        'total_amount_kobo' => 'integer',
        'is_delayed' => 'boolean',
        'cancellation_requested' => 'boolean',
        'failed_attempts_count' => 'integer',
        'redelivery_count' => 'integer',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'dispatched_at' => 'datetime',
        'ready_for_collection_at' => 'datetime',
        'delivered_at' => 'datetime',
        'customer_confirmed_receipt_at' => 'datetime',
        'collected_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'delayed_at' => 'datetime',
        'delay_resolved_at' => 'datetime',
        'delay_new_eta' => 'datetime',
        'promised_eta' => 'datetime',
        'cancellation_requested_at' => 'datetime',
    ];

    /**
     * Transient property holding the plaintext token for one-time return to the guest.
     */
    public ?string $transient_plaintext_guest_token = null;

    protected static function booted(): void
    {
        static::deleting(function (Order $order) {
            throw new LogicException("Historical orders are permanent financial records and cannot be deleted (Order: {$order->reference}).");
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('created_at', 'asc');
    }

    public function paymentEvidence(): HasMany
    {
        return $this->hasMany(PaymentEvidence::class)->orderBy('uploaded_at', 'desc');
    }

    public function latestEvidence(): HasOne
    {
        return $this->hasOne(PaymentEvidence::class)->where('is_latest', true);
    }

    public function paymentVerifications(): HasMany
    {
        return $this->hasMany(PaymentVerification::class)->orderBy('verified_at', 'desc');
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(OrderNotification::class)->orderBy('created_at', 'desc');
    }

    public function collectionCodes(): HasMany
    {
        return $this->hasMany(OrderCollectionCode::class)->orderBy('created_at', 'desc');
    }

    public function activeCollectionCode(): HasOne
    {
        return $this->hasOne(OrderCollectionCode::class)->where('status', 'active');
    }

    public function handover(): HasOne
    {
        return $this->hasOne(OrderHandover::class);
    }

    public function handovers(): HasMany
    {
        return $this->hasMany(OrderHandover::class)->orderBy('created_at', 'desc');
    }

    public function deliveryProblems(): HasMany
    {
        return $this->hasMany(DeliveryProblem::class)->orderBy('created_at', 'desc');
    }

    public function openDeliveryProblem(): HasOne
    {
        return $this->hasOne(DeliveryProblem::class)
            ->whereIn('status', DeliveryProblem::OPEN_STATUSES)
            ->latest('created_at');
    }

    public function getSubtotalMoneyAttribute(): Money
    {
        return Money::fromKobo($this->subtotal_kobo);
    }

    public function getDeliveryFeeMoneyAttribute(): Money
    {
        return Money::fromKobo($this->delivery_fee_kobo);
    }

    public function getTotalAmountMoneyAttribute(): Money
    {
        return Money::fromKobo($this->total_amount_kobo);
    }

    public function isPaid(): bool
    {
        return $this->payment_status === self::PAYMENT_PAID;
    }

    public function isExpired(): bool
    {
        return $this->payment_status === self::PAYMENT_EXPIRED;
    }

    public function canBeCancelledDirectlyByClient(): bool
    {
        return $this->payment_status === self::PAYMENT_AWAITING_PAYMENT;
    }

    public function canRequestCancellation(): bool
    {
        return $this->payment_status === self::PAYMENT_VERIFICATION_PENDING && !$this->cancellation_requested;
    }

    public function isReadyForCollection(): bool
    {
        return $this->fulfilment_status === self::FULFILMENT_READY_FOR_COLLECTION;
    }

    public function isShipped(): bool
    {
        return $this->fulfilment_status === self::FULFILMENT_SHIPPED;
    }

    public function isDelivered(): bool
    {
        return $this->fulfilment_status === self::FULFILMENT_DELIVERED;
    }

    public function isCollected(): bool
    {
        return $this->fulfilment_status === self::FULFILMENT_COLLECTED;
    }

    public function canStartPicking(): bool
    {
        return $this->isPaid() && $this->fulfilment_status === self::FULFILMENT_PROCESSING;
    }

    public function canPack(): bool
    {
        if (!$this->isPaid() || $this->fulfilment_status !== self::FULFILMENT_PICKING) {
            return false;
        }

        return $this->items->isNotEmpty() && $this->items->every(fn (OrderItem $item) => $item->isFullyPicked());
    }

    public function canMarkReady(): bool
    {
        return $this->isPaid() && $this->fulfilment_status === self::FULFILMENT_PACKED;
    }

    public function canDispatch(): bool
    {
        return $this->isPaid()
            && $this->fulfilment_type === 'delivery'
            && in_array($this->fulfilment_status, [self::FULFILMENT_PACKED, self::FULFILMENT_READY], true)
            && ($this->stock_reservation_status !== self::STOCK_DEDUCTED || $this->fulfilment_cycle === 'redelivery');
    }

    public function canHandover(): bool
    {
        return $this->isPaid()
            && $this->fulfilment_type === 'collection'
            && $this->fulfilment_status === self::FULFILMENT_READY_FOR_COLLECTION
            && $this->stock_reservation_status !== self::STOCK_DEDUCTED
            && !$this->hasOpenDeliveryProblem();
    }

    public function hasOpenDeliveryProblem(): bool
    {
        if ($this->relationLoaded('deliveryProblems')) {
            return $this->deliveryProblems->contains(fn (DeliveryProblem $problem) => $problem->isOpen());
        }

        return $this->deliveryProblems()->whereIn('status', DeliveryProblem::OPEN_STATUSES)->exists();
    }

    public function canMarkDelayed(): bool
    {
        return $this->isPaid()
            && in_array($this->fulfilment_status, [
                self::FULFILMENT_PROCESSING,
                self::FULFILMENT_PICKING,
                self::FULFILMENT_PACKED,
                self::FULFILMENT_READY,
                self::FULFILMENT_READY_FOR_COLLECTION,
                self::FULFILMENT_SHIPPED,
            ], true);
    }

    public function canMarkDelivered(): bool
    {
        return $this->isPaid()
            && $this->fulfilment_type === 'delivery'
            && $this->fulfilment_status === self::FULFILMENT_SHIPPED;
    }

    public function canRecordFailedAttempt(): bool
    {
        return $this->isPaid()
            && $this->fulfilment_type === 'delivery'
            && $this->fulfilment_status === self::FULFILMENT_SHIPPED;
    }

    public function canReportDeliveryProblem(bool $isStaff = false): bool
    {
        if (!$this->isPaid() || $this->hasOpenDeliveryProblem()) {
            return false;
        }

        $eligibleStatuses = [
            self::FULFILMENT_SHIPPED,
            self::FULFILMENT_DELIVERED,
            self::FULFILMENT_COLLECTED,
        ];

        // Collection-counter discrepancies before handover (FULFILMENT-REPORTS-SPEC §5)
        if ($this->fulfilment_type === 'collection' && $this->fulfilment_status === self::FULFILMENT_READY_FOR_COLLECTION) {
            $eligibleStatuses[] = self::FULFILMENT_READY_FOR_COLLECTION;
        }

        return in_array($this->fulfilment_status, $eligibleStatuses, true);
    }

    public function recordStatusHistory(
        string $statusType,
        string $from,
        string $to,
        string $actorRole,
        ?string $customerMessage = null,
        ?string $internalNote = null,
        ?int $actorId = null,
        ?string $delayReason = null,
        ?string $newEta = null
    ): OrderStatusHistory {
        return $this->statusHistory()->create([
            'status_type' => $statusType,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $actorId,
            'actor_role' => $actorRole,
            'customer_message' => $customerMessage,
            'internal_note' => $internalNote,
            'delay_reason' => $delayReason,
            'new_eta' => $newEta,
        ]);
    }
}

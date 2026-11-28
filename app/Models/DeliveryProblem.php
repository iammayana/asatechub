<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class DeliveryProblem extends Model
{
    use HasFactory;

    // Problem Types (FULFILMENT-REPORTS-SPEC §5)
    public const TYPE_WRONG_ITEM = 'wrong_item';
    public const TYPE_DAMAGED_ITEM = 'damaged_item';
    public const TYPE_ORDER_NOT_RECEIVED = 'order_not_received';
    public const TYPE_MISSING_ITEM = 'missing_item';
    public const TYPE_COLLECTION_ISSUE = 'collection_issue';
    public const TYPE_OTHER = 'other';

    public const PROBLEM_TYPES = [
        self::TYPE_WRONG_ITEM => 'Wrong item delivered',
        self::TYPE_DAMAGED_ITEM => 'Damaged item or packaging',
        self::TYPE_ORDER_NOT_RECEIVED => 'Order not received',
        self::TYPE_MISSING_ITEM => 'Missing item from parcel',
        self::TYPE_COLLECTION_ISSUE => 'Problem reported at collection counter',
        self::TYPE_OTHER => 'Other delivery problem',
    ];

    // Lifecycle Statuses
    public const STATUS_REPORTED = 'reported';
    public const STATUS_INVESTIGATING = 'investigating';
    public const STATUS_TRIAGE_REDELIVER = 'triage_redeliver';
    public const STATUS_TRIAGE_REPLACE = 'triage_replace';
    public const STATUS_TRIAGE_REFUND = 'triage_refund';
    public const STATUS_RESOLVED = 'resolved';
    public const STATUS_CLOSED = 'closed';

    public const OPEN_STATUSES = [
        self::STATUS_REPORTED,
        self::STATUS_INVESTIGATING,
        self::STATUS_TRIAGE_REDELIVER,
        self::STATUS_TRIAGE_REPLACE,
        self::STATUS_TRIAGE_REFUND,
    ];

    // Triage Decisions (FULFILMENT-REPORTS-SPEC §5)
    public const DECISION_REDELIVER = 'redeliver';
    public const DECISION_REPLACE = 'replace';
    public const DECISION_REFUND = 'refund';
    public const DECISION_INVESTIGATE = 'investigate';

    public const TRIAGE_DECISIONS = [
        self::DECISION_INVESTIGATE => 'Investigate — contact courier / customer first',
        self::DECISION_REDELIVER => 'Redeliver — same items, new fulfilment task',
        self::DECISION_REPLACE => 'Replace — swap item (new fulfilment task)',
        self::DECISION_REFUND => 'Refund — route to Refund workflow (never auto-refunds)',
    ];

    protected $fillable = [
        'reference',
        'order_id',
        'affected_order_item_id',
        'submitted_by_user_id',
        'submitted_by_actor_type',
        'problem_type',
        'description',
        'evidence_paths',
        'status',
        'triage_decision',
        'triage_notes',
        'customer_resolution_note',
        'triaged_by_user_id',
        'triaged_at',
        'resolved_by_user_id',
        'resolved_at',
    ];

    /**
     * Never auto-serialize internal triage notes or private storage paths.
     */
    protected $hidden = [
        'triage_notes',
        'evidence_paths',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'affected_order_item_id' => 'integer',
        'submitted_by_user_id' => 'integer',
        'triaged_by_user_id' => 'integer',
        'resolved_by_user_id' => 'integer',
        'evidence_paths' => 'array',
        'triaged_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (DeliveryProblem $problem) {
            throw new LogicException("Delivery problem reports stay on the order history permanently and cannot be deleted ({$problem->reference}).");
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function affectedOrderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'affected_order_item_id');
    }

    public function submittedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_user_id');
    }

    public function triagedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triaged_by_user_id');
    }

    public function resolvedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function getProblemTypeLabelAttribute(): string
    {
        return self::PROBLEM_TYPES[$this->problem_type] ?? ucfirst(str_replace('_', ' ', (string) $this->problem_type));
    }
}

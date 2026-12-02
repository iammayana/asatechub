<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Categorized Frequently Asked Question with editorial approval workflow.
 */
class Faq extends Model
{
    use HasFactory;

    public const CATEGORY_ORDERS = 'orders';

    public const CATEGORY_PAYMENTS = 'payments';

    public const CATEGORY_DELIVERY = 'delivery';

    public const CATEGORY_REPAIRS = 'repairs';

    public const CATEGORY_RETURNS_REFUNDS = 'returns_refunds';

    public const CATEGORIES = [
        self::CATEGORY_ORDERS,
        self::CATEGORY_PAYMENTS,
        self::CATEGORY_DELIVERY,
        self::CATEGORY_REPAIRS,
        self::CATEGORY_RETURNS_REFUNDS,
    ];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_UNPUBLISHED = 'unpublished';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_AWAITING_APPROVAL,
        self::STATUS_PUBLISHED,
        self::STATUS_REJECTED,
        self::STATUS_UNPUBLISHED,
    ];

    protected $fillable = [
        'question',
        'answer',
        'category',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED);
    }
}

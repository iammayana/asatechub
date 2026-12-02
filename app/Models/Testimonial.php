<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Customer testimonial with explicit consent snapshot and Owner approval state.
 */
class Testimonial extends Model
{
    use HasFactory;

    public const CONSENT_VERSION_V1 = 'v1.0';

    public const CONSENT_TEXT_V1 = 'I give ASATECHUB permission to publish this testimonial on its website, with my name as shown above.';

    public const STATUS_AWAITING_APPROVAL = 'awaiting_approval';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_UNPUBLISHED = 'unpublished';

    public const STATUSES = [
        self::STATUS_AWAITING_APPROVAL,
        self::STATUS_PUBLISHED,
        self::STATUS_REJECTED,
        self::STATUS_UNPUBLISHED,
    ];

    protected $fillable = [
        'user_id',
        'display_name',
        'organisation',
        'product_or_service',
        'testimonial_text',
        'rating',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'has_permission' => 'boolean',
            'permission_recorded_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'published_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function hasValidConsent(): bool
    {
        return $this->has_permission === true
            && ! empty($this->consent_text_version)
            && ! empty($this->consent_text_snapshot)
            && $this->permission_recorded_at !== null;
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PUBLISHED)
            ->where('has_permission', true)
            ->whereNotNull('consent_text_version')
            ->whereNotNull('consent_text_snapshot')
            ->whereNotNull('permission_recorded_at');
    }
}

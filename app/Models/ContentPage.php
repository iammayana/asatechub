<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Editorial CMS page/section (about, service description, or legal draft).
 */
class ContentPage extends Model
{
    use HasFactory;

    public const TYPE_ABOUT_SECTION = 'about_section';

    public const TYPE_SERVICE_DESCRIPTION = 'service_description';

    public const TYPE_LEGAL_PAGE = 'legal_page';

    public const TYPES = [
        self::TYPE_ABOUT_SECTION,
        self::TYPE_SERVICE_DESCRIPTION,
        self::TYPE_LEGAL_PAGE,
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
        'type',
        'title',
        'slug',
        'body',
        'meta_description',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    public function images(): HasMany
    {
        return $this->hasMany(ContentImage::class)->orderBy('display_order')->orderBy('id');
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

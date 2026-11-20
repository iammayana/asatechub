<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class OrderCollectionCode extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_USED = 'used';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_LOCKED = 'locked';
    public const STATUS_REVOKED = 'revoked';

    protected $fillable = [
        'order_id',
        'code_hash',
        'code_encrypted',
        'key_version',
        'failed_attempts',
        'locked_until',
        'expires_at',
        'status',
        'reissued_from_id',
        'created_by_user_id',
        'verified_by_user_id',
        'verified_at',
    ];

    /**
     * SENSITIVE SECURITY BOUNDARIES:
     * Never serialize code hashes or encrypted payloads into standard JSON responses.
     */
    protected $hidden = [
        'code_hash',
        'code_encrypted',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'key_version' => 'integer',
        'failed_attempts' => 'integer',
        'locked_until' => 'datetime',
        'expires_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new LogicException('Collection code security records are immutable audit assets and cannot be deleted.');
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function verifiedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by_user_id');
    }

    public function reissuedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reissued_from_id');
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && now()->lt($this->locked_until);
    }

    public function isExpired(): bool
    {
        return now()->gt($this->expires_at);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }
}

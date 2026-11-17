<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceWarranty extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_VOIDED = 'voided';
    public const STATUS_CLAIMED = 'claimed';

    public const DEFAULT_DURATION_DAYS = 30;

    protected $fillable = [
        'service_job_id',
        'service_handover_id',
        'warranty_reference',
        'duration_days',
        'starts_at',
        'expires_at',
        'status',
        'coverage_snapshot',
        'certificate_data',
        'voided_at',
        'voided_by_id',
        'void_reason',
    ];

    protected $casts = [
        'duration_days' => 'integer',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'coverage_snapshot' => 'array',
        'certificate_data' => 'array',
        'voided_at' => 'datetime',
    ];

    public function serviceJob(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function handover(): BelongsTo
    {
        return $this->belongsTo(ServiceHandover::class, 'service_handover_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_id');
    }

    /**
     * Check if warranty is currently active.
     * Inclusive start, exclusive expiry: now >= starts_at && now < expires_at.
     */
    public function isActive(): bool
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return false;
        }

        $now = now();
        return $now->gte($this->starts_at) && $now->lt($this->expires_at);
    }

    /**
     * Check if warranty is expired.
     */
    public function isExpired(): bool
    {
        return now()->gte($this->expires_at);
    }

    /**
     * Calculate remaining days in warranty window.
     */
    public function daysRemaining(): int
    {
        if (!$this->isActive()) {
            return 0;
        }

        return max(0, (int) ceil(now()->floatDiffInDays($this->expires_at, false)));
    }

    /**
     * Format start timestamp in Nigeria timezone (Africa/Lagos).
     */
    public function formattedStartsAt(string $timezone = 'Africa/Lagos'): string
    {
        return $this->starts_at->setTimezone($timezone)->format('d M Y, h:i A \W\A\T');
    }

    /**
     * Format expiry timestamp in Nigeria timezone (Africa/Lagos).
     */
    public function formattedExpiresAt(string $timezone = 'Africa/Lagos'): string
    {
        return $this->expires_at->setTimezone($timezone)->format('d M Y, h:i A \W\A\T');
    }

    /**
     * Void the warranty with audit trail.
     */
    public function void(User $staff, string $reason): void
    {
        $this->update([
            'status' => self::STATUS_VOIDED,
            'voided_at' => now(),
            'voided_by_id' => $staff->id,
            'void_reason' => $reason,
        ]);
    }
}

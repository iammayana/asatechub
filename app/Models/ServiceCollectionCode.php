<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class ServiceCollectionCode extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_CONSUMED = 'consumed';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_REVOKED = 'revoked';
    public const STATUS_LOCKED = 'locked';

    public const MAX_ATTEMPTS = 3;
    public const LOCKOUT_MINUTES = 15;
    public const ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ'; // Base31: 8 digits + 23 uppercase letters (887,503,681 permutations)
    public const CODE_LENGTH = 6;
    public const VALIDITY_DAYS = 14;

    protected $fillable = [
        'service_job_id',
        'code_hash',
        'code_encrypted',
        'status',
        'failed_attempts',
        'locked_until',
        'expires_at',
        'consumed_at',
        'consumed_by_id',
        'revoked_at',
        'revoked_by_id',
        'revoked_reason',
    ];

    protected $casts = [
        'failed_attempts' => 'integer',
        'locked_until' => 'datetime',
        'expires_at' => 'datetime',
        'consumed_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function serviceJob(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function consumedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consumed_by_id');
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_id');
    }

    /**
     * Normalize code by stripping hyphens and spaces and uppercasing.
     */
    public static function normalize(string $raw): string
    {
        return strtoupper(preg_replace('/[^23456789A-HJ-KM-NP-Z]/i', '', $raw) ?? '');
    }

    /**
     * Compute constant-time HMAC SHA-256 hash.
     */
    public static function hash(string $raw): string
    {
        return hash_hmac('sha256', self::normalize($raw), (string) config('app.key'));
    }

    /**
     * Symmetrically encrypt code for authenticated customer retrieval.
     */
    public static function encryptCode(string $raw): string
    {
        return Crypt::encryptString(self::normalize($raw));
    }

    /**
     * Decrypt code strictly for authenticated customer viewing.
     */
    public function decryptCode(): ?string
    {
        try {
            return Crypt::decryptString($this->code_encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Generate cryptographically secure Base31 6-character collection code.
     */
    public static function generateRawCode(): string
    {
        $alphabet = self::ALPHABET;
        $maxIndex = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= $alphabet[random_int(0, $maxIndex)];
        }

        return $code;
    }

    /**
     * Format 6-character code as XXX-XXX.
     */
    public static function formatCode(string $raw): string
    {
        $normalized = self::normalize($raw);
        if (strlen($normalized) === 6) {
            return substr($normalized, 0, 3) . '-' . substr($normalized, 3, 3);
        }
        return $normalized;
    }

    /**
     * Check if given raw code matches this stored code hash in constant time.
     */
    public function matches(string $raw): bool
    {
        $computedHash = self::hash($raw);
        return hash_equals($this->code_hash, $computedHash);
    }

    /**
     * Check if code is expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    /**
     * Check if code is locked out due to failed attempts.
     */
    public function isLocked(): bool
    {
        if ($this->status === self::STATUS_LOCKED) {
            if ($this->locked_until && $this->locked_until->isFuture()) {
                return true;
            }
            // If lockout period elapsed, revert to active
            $this->update([
                'status' => self::STATUS_ACTIVE,
                'failed_attempts' => 0,
                'locked_until' => null,
            ]);
            return false;
        }

        return false;
    }

    /**
     * Check if code can be validated/redeemed.
     */
    public function isValid(): bool
    {
        if ($this->status !== self::STATUS_ACTIVE) {
            return false;
        }

        if ($this->isExpired()) {
            $this->update(['status' => self::STATUS_EXPIRED]);
            return false;
        }

        if ($this->isLocked()) {
            return false;
        }

        return true;
    }

    /**
     * Record a failed verification attempt and lock if threshold reached.
     */
    public function recordFailedAttempt(): int
    {
        $attempts = $this->failed_attempts + 1;
        $updates = ['failed_attempts' => $attempts];

        if ($attempts >= self::MAX_ATTEMPTS) {
            $updates['status'] = self::STATUS_LOCKED;
            $updates['locked_until'] = now()->addMinutes(self::LOCKOUT_MINUTES);
        }

        $this->update($updates);

        return $attempts;
    }

    /**
     * Reset failed attempts after successful verification.
     */
    public function resetFailedAttempts(): void
    {
        if ($this->failed_attempts > 0) {
            $this->update(['failed_attempts' => 0]);
        }
    }

    /**
     * Mark code as consumed at physical handover.
     */
    public function consume(User $staff): void
    {
        $this->update([
            'status' => self::STATUS_CONSUMED,
            'consumed_at' => now(),
            'consumed_by_id' => $staff->id,
        ]);
    }

    /**
     * Revoke code (e.g. on reissue or payment reversal).
     */
    public function revoke(User $staff, string $reason): void
    {
        $this->update([
            'status' => self::STATUS_REVOKED,
            'revoked_at' => now(),
            'revoked_by_id' => $staff->id,
            'revoked_reason' => $reason,
        ]);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use RuntimeException;

/**
 * Custom Eloquent Query Builder for AuditLog enforcing query-layer immutability.
 */
class AuditLogBuilder extends Builder
{
    public function update(array $values): int
    {
        throw new RuntimeException("Audit logs are append-only and immutable. Eloquent query updates are strictly forbidden.");
    }

    public function delete(): mixed
    {
        throw new RuntimeException("Audit logs are append-only and immutable. Eloquent query deletions are strictly forbidden.");
    }
}

class AuditLog extends Model
{
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'action',
        'auditable_type',
        'auditable_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'created_at' => 'datetime',
    ];

    /**
     * Intercept model events to prevent saves on existing models or deletions.
     */
    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException("Audit logs are append-only and immutable. Updates are strictly forbidden.");
        });

        static::deleting(function () {
            throw new RuntimeException("Audit logs are append-only and immutable. Deletion is strictly forbidden.");
        });
    }

    /**
     * Bind custom query builder for Eloquent bulk operations.
     */
    public function newEloquentBuilder($query): AuditLogBuilder
    {
        return new AuditLogBuilder($query);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Prevent updates to preserve append-only immutability.
     */
    public function update(array $attributes = [], array $options = []): bool
    {
        throw new RuntimeException("Audit logs are append-only and immutable. Updates are strictly forbidden.");
    }

    /**
     * Prevent deletion to preserve append-only immutability.
     */
    public function delete(): ?bool
    {
        throw new RuntimeException("Audit logs are append-only and immutable. Deletion is strictly forbidden.");
    }

    /**
     * Static helper to record an append-only audit entry.
     */
    public static function record(
        string $action,
        ?Model $auditable = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $userId = null
    ): self {
        $user = auth()->user();
        $effectiveUserId = $userId ?? $user?->id;

        return self::create([
            'user_id' => $effectiveUserId,
            'action' => $action,
            'auditable_type' => $auditable ? get_class($auditable) : null,
            'auditable_id' => $auditable ? (string) $auditable->getKey() : null,
            'old_values' => $oldValues ? self::sanitizeSensitiveValues($oldValues) : null,
            'new_values' => $newValues ? self::sanitizeSensitiveValues($newValues) : null,
            'ip_address' => request()?->ip(),
            'user_agent' => request()?->userAgent(),
        ]);
    }

    /**
     * Mask sensitive attributes such as bank accounts, passwords, and tokens.
     */
    public static function sanitizeSensitiveValues(array $values): array
    {
        $sensitiveKeys = [
            'password',
            'password_confirmation',
            'account_number',
            'bank_account_number',
            'secret',
            'api_key',
            'token',
            'remember_token',
        ];

        foreach ($values as $key => $value) {
            if (is_array($value)) {
                $values[$key] = self::sanitizeSensitiveValues($value);
            } elseif (in_array(strtolower($key), $sensitiveKeys, true) && is_string($value)) {
                if (str_contains(strtolower($key), 'account') && strlen($value) >= 4) {
                    $values[$key] = '••••' . substr($value, -4);
                } else {
                    $values[$key] = '[MASKED_SECRET]';
                }
            }
        }

        return $values;
    }
}

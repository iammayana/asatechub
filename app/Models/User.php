<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use RuntimeException;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'role_id',
        'is_active',
        'deactivated_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'deactivated_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function isOwner(): bool
    {
        return $this->role?->name === Role::OWNER;
    }

    public function isSales(): bool
    {
        return $this->role?->name === Role::SALES;
    }

    public function isTechnician(): bool
    {
        return $this->role?->name === Role::TECHNICIAN;
    }

    public function isStaff(): bool
    {
        return $this->role !== null && in_array($this->role->name, Role::STAFF_ROLES, true);
    }

    public function isCustomer(): bool
    {
        return $this->role_id === null;
    }

    public function hasRole(string $roleName): bool
    {
        return $this->role?->name === $roleName;
    }

    public function scopeStaff(Builder $query): Builder
    {
        return $query->whereNotNull('role_id');
    }

    public function scopeCustomers(Builder $query): Builder
    {
        return $query->whereNull('role_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Deactivate user with invariant check: Never deactivate the last active Owner.
     */
    public function deactivate(): bool
    {
        if ($this->isOwner()) {
            $activeOwnersCount = static::whereHas('role', function ($q) {
                $q->where('name', Role::OWNER);
            })->where('is_active', true)->count();

            if ($activeOwnersCount <= 1 && $this->is_active) {
                throw new RuntimeException("Cannot deactivate the last active Owner. System must retain at least one active Owner.");
            }
        }

        $this->update([
            'is_active' => false,
            'deactivated_at' => now(),
        ]);

        return true;
    }
}

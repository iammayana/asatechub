<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        'whatsapp_phone',
        'role_id',
        'is_active',
        'optional_order_updates_email',
        'optional_service_updates_email',
        'deactivated_at',
        'remember_token',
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
            'optional_order_updates_email' => 'boolean',
            'optional_service_updates_email' => 'boolean',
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
     * Uses pessimistic row lock on the Owner role to serialize concurrent deactivations.
     */
    public function deactivate(): bool
    {
        return \Illuminate\Support\Facades\DB::transaction(function () {
            if ($this->isOwner()) {
                $ownerRole = Role::where('name', Role::OWNER)->lockForUpdate()->firstOrFail();
                $lockedUser = static::where('id', $this->id)->lockForUpdate()->firstOrFail();

                $activeOwnersCount = static::where('role_id', $ownerRole->id)
                    ->where('is_active', true)
                    ->count();

                if ($activeOwnersCount <= 1 && $lockedUser->is_active) {
                    throw new RuntimeException("Cannot deactivate the last active Owner. System must retain at least one active Owner.");
                }
            }

            $this->update([
                'is_active' => false,
                'deactivated_at' => now(),
            ]);

            return true;
        });
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function customerServiceJobs(): HasMany
    {
        return $this->hasMany(ServiceJob::class, 'customer_id');
    }

    public function assignedServiceJobs(): HasMany
    {
        return $this->hasMany(ServiceJob::class, 'assigned_technician_id');
    }

    public function requestedJobParts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ServiceJobPart::class, 'requested_by_id');
    }

    public function workshopPartMovements(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WorkshopPartMovement::class, 'staff_id');
    }

    public function verifiedServicePayments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ServicePayment::class, 'staff_id');
    }

    public function claimedBankTransactions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(BankTransactionClaim::class, 'claimed_by_id');
    }

    public function issuedServiceReceipts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ServiceReceipt::class, 'issued_by_id');
    }

    public function reviewedServicePaymentEvidence(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ServicePaymentEvidence::class, 'reviewed_by_id');
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class)
            ->orderByDesc('is_default')
            ->orderByDesc('id');
    }

    public function emailChangeRequests(): HasMany
    {
        return $this->hasMany(EmailChangeRequest::class)->orderByDesc('id');
    }

    public function testimonials(): HasMany
    {
        return $this->hasMany(Testimonial::class)->orderByDesc('id');
    }
}

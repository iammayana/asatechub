<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class ServiceReceipt extends Model
{
    use HasFactory;

    public const STATUS_ISSUED = 'issued';
    public const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'service_job_id',
        'service_payment_id',
        'receipt_number',
        'issued_by_id',
        'customer_name',
        'customer_phone',
        'customer_email',
        'amount_paid_kobo',
        'total_service_amount_kobo',
        'balance_remaining_kobo',
        'fitted_parts_snapshot',
        'services_rendered_snapshot',
        'payment_methods_summary',
        'excess_credit_note',
        'status',
        'voided_at',
        'voided_by_id',
        'void_reason',
        'issued_at',
    ];

    protected $casts = [
        'service_job_id' => 'integer',
        'service_payment_id' => 'integer',
        'issued_by_id' => 'integer',
        'amount_paid_kobo' => 'integer',
        'total_service_amount_kobo' => 'integer',
        'balance_remaining_kobo' => 'integer',
        'fitted_parts_snapshot' => 'array',
        'services_rendered_snapshot' => 'array',
        'payment_methods_summary' => 'array',
        'issued_at' => 'datetime',
        'voided_at' => 'datetime',
        'voided_by_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new LogicException('Service receipts are official tax audit documents and cannot be deleted.');
        });
    }

    /**
     * Mark an issued receipt as voided following an authorized payment reversal.
     */
    public function void(User $staff, string $reason): void
    {
        if ($this->status === self::STATUS_VOIDED) {
            return;
        }

        $this->update([
            'status' => self::STATUS_VOIDED,
            'voided_at' => now(),
            'voided_by_id' => $staff->id,
            'void_reason' => $reason,
        ]);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(ServiceJob::class, 'service_job_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(ServicePayment::class, 'service_payment_id');
    }

    public function issuedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by_id');
    }

    public function voidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by_id');
    }

    public function getAmountPaidMoneyAttribute(): Money
    {
        return Money::fromKobo($this->amount_paid_kobo);
    }

    public function getTotalServiceAmountMoneyAttribute(): Money
    {
        return Money::fromKobo($this->total_service_amount_kobo);
    }

    public function getBalanceRemainingMoneyAttribute(): Money
    {
        return Money::fromKobo($this->balance_remaining_kobo);
    }
}

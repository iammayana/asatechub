<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class PaymentEvidence extends Model
{
    use HasFactory;

    public $timestamps = false;
    protected $table = 'payment_evidence';

    protected $fillable = [
        'order_id',
        'transfer_reference',
        'amount_declared_kobo',
        'receipt_file_path',
        'receipt_file_mime',
        'receipt_file_size',
        'uploaded_at',
        'is_latest',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'amount_declared_kobo' => 'integer',
        'receipt_file_size' => 'integer',
        'is_latest' => 'boolean',
        'uploaded_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new LogicException('Payment evidence records are immutable audit records and cannot be updated.');
        });

        static::deleting(function () {
            throw new LogicException('Payment evidence records are permanent financial records and cannot be deleted.');
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function verification(): HasOne
    {
        return $this->hasOne(PaymentVerification::class);
    }

    public function getAmountDeclaredMoneyAttribute(): Money
    {
        return Money::fromKobo($this->amount_declared_kobo);
    }
}

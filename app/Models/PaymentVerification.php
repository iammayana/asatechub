<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PaymentVerification extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'order_id',
        'payment_evidence_id',
        'staff_id',
        'action',
        'receiving_bank_name',
        'receiving_account_number',
        'bank_transaction_id',
        'verified_amount_kobo',
        'rejection_reason',
        'staff_note',
        'approved_credit_identifier',
        'verified_at',
    ];

    protected $casts = [
        'order_id' => 'integer',
        'payment_evidence_id' => 'integer',
        'staff_id' => 'integer',
        'verified_amount_kobo' => 'integer',
        'verified_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::saving(function (PaymentVerification $verification) {
            if ($verification->action === 'approved') {
                if (empty($verification->approved_credit_identifier)) {
                    $verification->approved_credit_identifier = self::buildApprovedCreditIdentifier(
                        $verification->receiving_bank_name,
                        $verification->receiving_account_number,
                        $verification->bank_transaction_id ?? ''
                    );
                }
            } else {
                $verification->approved_credit_identifier = null;
            }
        });

        static::updating(function () {
            throw new LogicException('Payment verification records are immutable financial audits and cannot be updated.');
        });

        static::deleting(function () {
            throw new LogicException('Payment verification records are permanent financial audits and cannot be deleted.');
        });
    }

    /**
     * Build the canonical authoritative bank credit identity.
     * Enforces that bank credit is scoped to receiving institution, account, and official bank transaction identifier.
     */
    public static function buildApprovedCreditIdentifier(string $receivingBank, string $receivingAccount, string $bankTransactionId): string
    {
        $bank = strtolower(trim(preg_replace('/\s+/', ' ', $receivingBank)));
        $account = preg_replace('/[^0-9]/', '', $receivingAccount);
        $txId = strtoupper(trim(preg_replace('/\s+/', '', $bankTransactionId)));

        if (empty($bank) || empty($account) || empty($txId)) {
            throw new \InvalidArgumentException('Approved credit identifier requires non-empty receiving bank, account number, and bank transaction ID.');
        }

        return sprintf('%s:%s:%s', $bank, $account, $txId);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function evidence(): BelongsTo
    {
        return $this->belongsTo(PaymentEvidence::class, 'payment_evidence_id');
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function getVerifiedAmountMoneyAttribute(): Money
    {
        return Money::fromKobo($this->verified_amount_kobo);
    }
}

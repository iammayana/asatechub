<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

class BankTransactionClaim extends Model
{
    use HasFactory;

    public $timestamps = false;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'claim_identifier',
        'claimable_type',
        'claimable_id',
        'reference',
        'receiving_bank_name',
        'receiving_account_number',
        'bank_transaction_id',
        'verified_amount_kobo',
        'claimed_by_id',
        'claimed_at',
        'status',
        'reversed_at',
        'reversed_by_id',
        'reversal_reason',
        'reassigned_from_id',
        'reassignment_reason',
    ];

    protected $casts = [
        'claimable_id' => 'integer',
        'verified_amount_kobo' => 'integer',
        'claimed_by_id' => 'integer',
        'claimed_at' => 'datetime',
        'reversed_at' => 'datetime',
        'reversed_by_id' => 'integer',
        'reassigned_from_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleting(function () {
            throw new LogicException('Bank transaction claims are permanent financial audit records and cannot be deleted.');
        });
    }

    /**
     * Build the canonical authoritative bank credit identity.
     * Guarantees 100% byte-for-byte parity with retail approved_credit_identifier without double-hashing.
     */
    public static function buildClaimIdentifier(string $receivingBank, string $receivingAccount, string $bankTransactionId): string
    {
        $bank = strtolower(trim(preg_replace('/\s+/', ' ', $receivingBank)));
        $account = preg_replace('/[^0-9]/', '', $receivingAccount);
        $txId = strtoupper(trim(preg_replace('/\s+/', '', $bankTransactionId)));

        if (empty($bank) || empty($account) || empty($txId)) {
            throw new InvalidArgumentException('Claim identifier requires non-empty receiving bank, account number, and bank transaction ID.');
        }

        return sprintf('%s:%s:%s', $bank, $account, $txId);
    }

    /**
     * Atomically claim a verified bank credit.
     * Throws ValidationException if this credit identifier is already claimed in the system.
     */
    public static function claimCredit(
        string $claimIdentifier,
        string $claimableType,
        int $claimableId,
        string $reference,
        string $receivingBank,
        string $receivingAccount,
        string $bankTransactionId,
        int $verifiedAmountKobo,
        int $claimedById
    ): self {
        // Pre-check for duplicate credit (whether active or reversed, claim is permanently locked)
        $existing = self::where('claim_identifier', $claimIdentifier)->first();
        if ($existing) {
            $statusNote = $existing->status === self::STATUS_REVERSED ? ' (previously reversed)' : '';
            throw ValidationException::withMessages([
                'bank_transaction_id' => [
                    "Bank transaction reference '{$bankTransactionId}' has already been credited to another order or service transaction ({$existing->reference}){$statusNote}."
                ]
            ]);
        }

        return self::create([
            'claim_identifier' => $claimIdentifier,
            'claimable_type' => $claimableType,
            'claimable_id' => $claimableId,
            'reference' => $reference,
            'receiving_bank_name' => $receivingBank,
            'receiving_account_number' => $receivingAccount,
            'bank_transaction_id' => $bankTransactionId,
            'verified_amount_kobo' => $verifiedAmountKobo,
            'claimed_by_id' => $claimedById,
            'claimed_at' => now(),
            'status' => self::STATUS_ACTIVE,
        ]);
    }

    /**
     * Reverse an active claim.
     * The row is retained permanently to prevent reuse of the official bank credit identifier.
     */
    public function reverse(User $staff, string $reason): void
    {
        if ($this->status === self::STATUS_REVERSED) {
            return;
        }

        $this->update([
            'status' => self::STATUS_REVERSED,
            'reversed_at' => now(),
            'reversed_by_id' => $staff->id,
            'reversal_reason' => $reason,
        ]);
    }

    /**
     * Owner-controlled reassignment of a bank credit.
     * Preserves immutable provenance and historical chain.
     */
    public function reassign(Model $targetClaimable, string $targetReference, User $owner, string $reason): self
    {
        if (!$owner->hasRole('owner')) {
            throw new LogicException('Only an Owner can reassign a bank transaction credit.');
        }

        return DB::transaction(function () use ($targetClaimable, $targetReference, $owner, $reason) {
            // Mark current claim as reversed with audit reason
            $this->reverse($owner, "Reassigned to {$targetReference}. Reason: {$reason}");

            // Create linked successor claim
            $newClaim = self::create([
                'claim_identifier' => $this->claim_identifier . ':reassigned:' . now()->timestamp,
                'claimable_type' => $targetClaimable->getMorphClass(),
                'claimable_id' => $targetClaimable->getKey(),
                'reference' => $targetReference,
                'receiving_bank_name' => $this->receiving_bank_name,
                'receiving_account_number' => $this->receiving_account_number,
                'bank_transaction_id' => $this->bank_transaction_id,
                'verified_amount_kobo' => $this->verified_amount_kobo,
                'claimed_by_id' => $owner->id,
                'claimed_at' => now(),
                'status' => self::STATUS_ACTIVE,
                'reassigned_from_id' => $this->id,
                'reassignment_reason' => $reason,
            ]);

            AuditLog::record(
                action: 'bank_transaction_claim_reassigned',
                auditable: $this,
                oldValues: [
                    'reference' => $this->reference,
                    'status' => self::STATUS_ACTIVE,
                ],
                newValues: [
                    'reassigned_to' => $targetReference,
                    'new_claim_id' => $newClaim->id,
                    'reason' => $reason,
                ],
                userId: $owner->id
            );

            return $newClaim;
        });
    }

    public function claimedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'claimed_by_id');
    }

    public function reversedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by_id');
    }

    public function reassignedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reassigned_from_id');
    }

    public function claimable(): MorphTo
    {
        return $this->morphTo();
    }

    public function getVerifiedAmountMoneyAttribute(): Money
    {
        return Money::fromKobo($this->verified_amount_kobo);
    }
}

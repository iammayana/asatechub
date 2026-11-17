<?php

declare(strict_types=1);

namespace App\Services\Services;

use App\Models\AuditLog;
use App\Models\BankTransactionClaim;
use App\Models\LaunchSetting;
use App\Models\ServiceJob;
use App\Models\ServiceJobPart;
use App\Models\ServicePayment;
use App\Models\ServicePaymentEvent;
use App\Models\ServicePaymentEvidence;
use App\Models\ServiceReceipt;
use App\Models\User;
use App\Support\ReferenceGenerator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class ServicePaymentVerificationService
{
    /**
     * Staff independent verification of customer bank transfer for service job.
     *
     * @param int $serviceJobId
     * @param array{
     *     staff_attestation: bool,
     *     receiving_bank_name: string,
     *     receiving_account_number: string,
     *     bank_transaction_id: string,
     *     verified_amount_kobo: int,
     *     staff_note?: string|null,
     *     payment_evidence_id?: int|null
     * } $data
     * @param User $staff
     * @return ServiceJob
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function verifyPayment(int $serviceJobId, array $data, User $staff): ServiceJob
    {
        // 1. Role Authorization Gate: Owner or authorized Sales only (Technician strictly denied)
        $this->authorizeStaff($staff);

        // 2. Explicit Staff Attestation Check
        if (($data['staff_attestation'] ?? false) !== true) {
            throw ValidationException::withMessages([
                'staff_attestation' => ['Staff must explicitly attest that they independently inspected the official receiving bank portal or statement to confirm funds.']
            ]);
        }

        // 3. Receiving Bank & Account Validation against Active Launch Configuration
        $configuredBank = LaunchSetting::get('bank_name');
        $configuredAccount = LaunchSetting::get('account_number');

        if (!empty($configuredBank) && trim($data['receiving_bank_name']) !== trim($configuredBank)) {
            throw ValidationException::withMessages([
                'receiving_bank_name' => ["Receiving bank ({$data['receiving_bank_name']}) does not match configured bank ({$configuredBank})."]
            ]);
        }

        if (!empty($configuredAccount) && trim($data['receiving_account_number']) !== trim($configuredAccount)) {
            throw ValidationException::withMessages([
                'receiving_account_number' => ['Receiving account number does not match configured account.']
            ]);
        }

        $bankTxId = trim($data['bank_transaction_id'] ?? '');
        if (empty($bankTxId)) {
            throw ValidationException::withMessages([
                'bank_transaction_id' => ['Official bank transaction identifier is required.']
            ]);
        }

        $verifiedAmountKobo = (int) ($data['verified_amount_kobo'] ?? 0);
        if ($verifiedAmountKobo <= 0) {
            throw ValidationException::withMessages([
                'verified_amount_kobo' => ['Verified amount must be greater than zero.']
            ]);
        }

        // 4. Atomic Verification Transaction with Bounded Retries
        return DB::transaction(function () use ($serviceJobId, $data, $staff, $bankTxId, $verifiedAmountKobo) {
            $job = ServiceJob::where('id', $serviceJobId)->lockForUpdate()->firstOrFail();

            // Operational Invariant: Pay-on-Ready policy (DEC-01)
            // Payments are accepted when job is in 'ready'
            if (!in_array($job->status, [ServiceJob::STATUS_READY, ServiceJob::STATUS_IN_REPAIR], true)) {
                throw ValidationException::withMessages([
                    'service_job' => ["Payment can only be verified when service job is in 'Ready' or 'In Repair' status. Current status: {$job->status}."]
                ]);
            }

            $payableKobo = $job->approvedEstimateTotalKobo();
            if ($payableKobo <= 0) {
                throw ValidationException::withMessages([
                    'service_job' => ['Cannot verify payment on a service job without an accepted estimate total.']
                ]);
            }

            // Canonical Credit Identifier (100% parity with retail approved_credit_identifier)
            $claimIdentifier = BankTransactionClaim::buildClaimIdentifier(
                $data['receiving_bank_name'],
                $data['receiving_account_number'],
                $bankTxId
            );

            // Cross-Ledger Atomic Claim (Throws ValidationException if already credited to an order or repair)
            BankTransactionClaim::claimCredit(
                claimIdentifier: $claimIdentifier,
                claimableType: 'service_job',
                claimableId: $job->id,
                reference: $job->reference,
                receivingBank: $data['receiving_bank_name'],
                receivingAccount: $data['receiving_account_number'],
                bankTransactionId: $bankTxId,
                verifiedAmountKobo: $verifiedAmountKobo,
                claimedById: $staff->id
            );

            // Cumulative Partial & Excess Payment Arithmetic
            $alreadyAppliedKobo = $job->totalAppliedPaymentsKobo();
            $outstandingKobo = max(0, $payableKobo - $alreadyAppliedKobo);

            if ($verifiedAmountKobo <= $outstandingKobo) {
                // Exact or partial settlement
                $appliedKobo = $verifiedAmountKobo;
                $excessKobo = 0;
                $excessStatus = ServicePayment::EXCESS_NONE;
                $excessReference = null;
            } else {
                // Excess overpayment
                $appliedKobo = $outstandingKobo;
                $excessKobo = $verifiedAmountKobo - $outstandingKobo;
                $excessStatus = ServicePayment::EXCESS_PENDING_OWNER_REVIEW;
                $excessReference = ReferenceGenerator::allocateExcessReference();
            }

            // Find linked evidence
            $evidenceId = $data['payment_evidence_id'] ?? $job->latestPaymentEvidence?->id;

            // Create Service Payment Ledger Record
            $payment = ServicePayment::create([
                'service_job_id' => $job->id,
                'payment_evidence_id' => $evidenceId,
                'staff_id' => $staff->id,
                'receiving_bank_name' => $data['receiving_bank_name'],
                'receiving_account_number' => $data['receiving_account_number'],
                'bank_transaction_id' => $bankTxId,
                'claim_identifier' => $claimIdentifier,
                'amount_verified_kobo' => $verifiedAmountKobo,
                'amount_applied_kobo' => $appliedKobo,
                'excess_amount_kobo' => $excessKobo,
                'excess_reference' => $excessReference,
                'excess_status' => $excessStatus,
                'staff_attestation' => true,
                'staff_note' => $data['staff_note'] ?? null,
                'status' => ServicePayment::STATUS_VERIFIED,
                'verified_at' => now(),
            ]);

            // Update Evidence Status if linked
            if ($evidenceId) {
                $evidence = ServicePaymentEvidence::find($evidenceId);
                if ($evidence && $evidence->service_job_id === $job->id) {
                    $evidence->update([
                        'review_status' => ServicePaymentEvidence::STATUS_APPROVED,
                        'reviewed_by_id' => $staff->id,
                        'reviewed_at' => now(),
                    ]);
                }
            }

            // Recalculate Job Cumulative Balances and Settlement State
            $totalApplied = $alreadyAppliedKobo + $appliedKobo;
            $job->paid_amount_kobo = $totalApplied;
            $job->evidence_review_status = ServiceJob::EVIDENCE_APPROVED;

            // Settle or Retain in Ready
            if ($totalApplied >= $payableKobo) {
                $job->financial_settlement_status = ($excessKobo > 0)
                    ? ServiceJob::SETTLEMENT_FULLY_PAID_WITH_EXCESS
                    : ServiceJob::SETTLEMENT_FULLY_PAID;

                // Operational Transition: Full payment unlocks collection clearance
                $job->status = ServiceJob::STATUS_AWAITING_COLLECTION;
                $job->save();

                // Official Receipt Issuance (RCP-YYYY-XXXX) strictly upon 100% verified settlement
                $this->issueReceipt($job, $payment, $staff, $totalApplied, $payableKobo, $excessKobo, $excessReference);

                // Generate Cryptographic Collection Code (DEC-3.5-01 Option B)
                app(ServiceCollectionCodeService::class)->generateForJob($job, $staff);
            } else {
                // Partial Payment: Retain in 'ready' (no receipt, no collection clearance)
                $job->financial_settlement_status = ServiceJob::SETTLEMENT_PARTIALLY_PAID;
                $job->save();
            }

            // Record Append-Only Financial Audit Events
            ServicePaymentEvent::record(
                serviceJobId: $job->id,
                eventType: ServicePaymentEvent::TYPE_PAYMENT_VERIFIED,
                actorId: $staff->id,
                actorRole: $staff->role->name,
                details: [
                    'payment_id' => $payment->id,
                    'verified_amount_kobo' => $verifiedAmountKobo,
                    'applied_kobo' => $appliedKobo,
                    'excess_kobo' => $excessKobo,
                    'excess_reference' => $excessReference,
                    'bank_transaction_id' => $bankTxId,
                    'settlement_status' => $job->financial_settlement_status,
                ],
                servicePaymentId: $payment->id
            );

            AuditLog::record(
                action: 'service_payment_verified',
                auditable: $job,
                oldValues: [
                    'paid_amount_kobo' => $alreadyAppliedKobo,
                    'status' => $job->getOriginal('status'),
                ],
                newValues: [
                    'paid_amount_kobo' => $totalApplied,
                    'status' => $job->status,
                    'verified_amount_kobo' => $verifiedAmountKobo,
                    'bank_transaction_id' => $bankTxId,
                    'staff_attestation' => true,
                ],
                userId: $staff->id
            );

            return $job;
        }, attempts: 3);
    }

    /**
     * Staff rejection of customer payment evidence.
     */
    public function rejectEvidence(int $serviceJobId, int $evidenceId, array $data, User $staff): ServiceJob
    {
        $this->authorizeStaff($staff);

        $allowedReasons = [
            'amount_mismatch',
            'transfer_not_found',
            'receipt_unclear',
            'wrong_reference',
        ];

        $reason = $data['rejection_reason'] ?? '';
        if (!in_array($reason, $allowedReasons, true)) {
            throw ValidationException::withMessages([
                'rejection_reason' => ['Please choose a valid rejection reason.']
            ]);
        }

        return DB::transaction(function () use ($serviceJobId, $evidenceId, $data, $staff, $reason) {
            $job = ServiceJob::where('id', $serviceJobId)->lockForUpdate()->firstOrFail();
            $evidence = ServicePaymentEvidence::where('id', $evidenceId)
                ->where('service_job_id', $job->id)
                ->lockForUpdate()
                ->firstOrFail();

            $evidence->update([
                'review_status' => ServicePaymentEvidence::STATUS_REJECTED,
                'rejection_reason' => $reason,
                'staff_rejection_note' => $data['staff_rejection_note'] ?? null,
                'reviewed_by_id' => $staff->id,
                'reviewed_at' => now(),
            ]);

            $job->evidence_review_status = ServiceJob::EVIDENCE_REJECTED;
            $job->save();

            ServicePaymentEvent::record(
                serviceJobId: $job->id,
                eventType: ServicePaymentEvent::TYPE_EVIDENCE_REJECTED,
                actorId: $staff->id,
                actorRole: $staff->role->name,
                details: [
                    'evidence_id' => $evidence->id,
                    'rejection_reason' => $reason,
                    'staff_rejection_note' => $data['staff_rejection_note'] ?? null,
                ]
            );

            AuditLog::record(
                action: 'service_payment_evidence_rejected',
                auditable: $job,
                oldValues: ['evidence_review_status' => ServiceJob::EVIDENCE_SUBMITTED],
                newValues: [
                    'evidence_review_status' => ServiceJob::EVIDENCE_REJECTED,
                    'rejection_reason' => $reason,
                ],
                userId: $staff->id
            );

            return $job;
        });
    }

    /**
     * Owner-only reversal of a verified payment.
     */
    public function reversePayment(int $paymentId, string $reason, User $owner): ServiceJob
    {
        if (!$owner->hasRole('owner')) {
            throw new AuthorizationException('Only an Owner can reverse a verified payment.');
        }

        return DB::transaction(function () use ($paymentId, $reason, $owner) {
            // Level 1 Lock: Aggregate root locked first to eliminate deadlock cycles
            $serviceJobId = DB::table('service_payments')->where('id', $paymentId)->value('service_job_id');
            if (!$serviceJobId) {
                throw new ModelNotFoundException("Payment {$paymentId} not found.");
            }
            $job = ServiceJob::where('id', $serviceJobId)->lockForUpdate()->firstOrFail();

            if ($job->status === ServiceJob::STATUS_COMPLETED) {
                throw ValidationException::withMessages([
                    'payment' => 'Cannot reverse payment for a service job that has already been completed and handed over.',
                ]);
            }

            // Level 2 Lock: Child payment record locked under parent lock
            $payment = ServicePayment::where('id', $paymentId)->lockForUpdate()->firstOrFail();

            if ($payment->status === ServicePayment::STATUS_REVERSED) {
                return $job;
            }

            // 1. Mark Payment as Reversed
            $payment->update([
                'status' => ServicePayment::STATUS_REVERSED,
                'reversed_at' => now(),
                'reversed_by_id' => $owner->id,
                'reversal_reason' => $reason,
            ]);

            // 2. Permanently Lock Bank Credit Claim (Unique constraint remains active)
            $claim = BankTransactionClaim::where('claim_identifier', $payment->claim_identifier)->first();
            if ($claim) {
                $claim->reverse($owner, $reason);
            }

            // 3. Void any issued receipt associated with this payment or job
            $receipts = ServiceReceipt::where('service_job_id', $job->id)
                ->where('status', ServiceReceipt::STATUS_ISSUED)
                ->get();

            foreach ($receipts as $receipt) {
                $receipt->void($owner, "Payment reversal: {$reason}");
            }

            // 4. Cancel excess liability if attached
            if ($payment->excess_status !== ServicePayment::EXCESS_NONE) {
                $payment->update(['excess_status' => ServicePayment::EXCESS_CANCELLED]);
            }

            // 5. Recalculate Job Cumulative Applied Payments and Status
            $job->recalculateSettlementStatus();

            // If job was awaiting_collection, revert back to ready and revoke active collection codes
            if (!$job->isFullyPaid()) {
                if ($job->status === ServiceJob::STATUS_AWAITING_COLLECTION) {
                    $job->status = ServiceJob::STATUS_READY;
                    $job->save();
                }
                app(ServiceCollectionCodeService::class)->revokeActiveCodes($job, "Payment {$payment->id} reversed by Owner: {$reason}", $owner);
            }

            ServicePaymentEvent::record(
                serviceJobId: $job->id,
                eventType: ServicePaymentEvent::TYPE_PAYMENT_REVERSED,
                actorId: $owner->id,
                actorRole: 'owner',
                details: [
                    'payment_id' => $payment->id,
                    'reversal_reason' => $reason,
                    'new_settlement_status' => $job->financial_settlement_status,
                ],
                servicePaymentId: $payment->id
            );

            AuditLog::record(
                action: 'service_payment_reversed',
                auditable: $job,
                oldValues: ['settlement_status' => ServiceJob::SETTLEMENT_FULLY_PAID],
                newValues: [
                    'payment_id' => $payment->id,
                    'settlement_status' => $job->financial_settlement_status,
                    'reversal_reason' => $reason,
                ],
                userId: $owner->id
            );

            return $job;
        });
    }

    /**
     * Owner-only recording of external bank payout for excess credit.
     */
    public function recordExternalRefund(int $paymentId, array $data, User $owner): ServicePayment
    {
        if (!$owner->hasRole('owner')) {
            throw new AuthorizationException('Only an Owner can authorize and record external refunds.');
        }

        $refundTxId = trim($data['refund_tx_id'] ?? '');
        if (empty($refundTxId)) {
            throw ValidationException::withMessages([
                'refund_tx_id' => ['Official external bank transfer transaction reference is mandatory.']
            ]);
        }

        return DB::transaction(function () use ($paymentId, $data, $owner, $refundTxId) {
            $payment = ServicePayment::where('id', $paymentId)->lockForUpdate()->firstOrFail();

            if ($payment->excess_amount_kobo <= 0) {
                throw new LogicException('This payment has no recorded excess customer credit.');
            }

            if ($payment->excess_status === ServicePayment::EXCESS_REFUND_COMPLETED) {
                return $payment;
            }

            $payment->update([
                'excess_status' => ServicePayment::EXCESS_REFUND_COMPLETED,
                'refund_completed_at' => now(),
                'refund_tx_id' => $refundTxId,
                'refund_notes' => $data['refund_notes'] ?? null,
            ]);

            ServicePaymentEvent::record(
                serviceJobId: $payment->service_job_id,
                eventType: ServicePaymentEvent::TYPE_EXCESS_REFUND_COMPLETED,
                actorId: $owner->id,
                actorRole: 'owner',
                details: [
                    'payment_id' => $payment->id,
                    'excess_reference' => $payment->excess_reference,
                    'excess_amount_kobo' => $payment->excess_amount_kobo,
                    'refund_tx_id' => $refundTxId,
                ],
                servicePaymentId: $payment->id
            );

            AuditLog::record(
                action: 'service_payment_excess_refunded',
                auditable: $payment->job,
                oldValues: ['excess_status' => ServicePayment::EXCESS_PENDING_OWNER_REVIEW],
                newValues: [
                    'excess_status' => ServicePayment::EXCESS_REFUND_COMPLETED,
                    'excess_reference' => $payment->excess_reference,
                    'refund_tx_id' => $refundTxId,
                ],
                userId: $owner->id
            );

            return $payment;
        });
    }

    /**
     * Issue official service receipt (RCP-YYYY-XXXX).
     */
    private function issueReceipt(
        ServiceJob $job,
        ServicePayment $payment,
        User $staff,
        int $amountPaidKobo,
        int $totalServiceAmountKobo,
        int $excessKobo,
        ?string $excessReference
    ): ServiceReceipt {
        $receiptNumber = ReferenceGenerator::allocateReceiptReference();

        // 1. Snapshot fitted workshop parts from Stage 3.3
        $fittedParts = $job->parts()
            ->whereIn('status', [ServiceJobPart::STATUS_ALLOCATED, ServiceJobPart::STATUS_RECEIVED, ServiceJobPart::STATUS_FITTED])
            ->get()
            ->map(fn (ServiceJobPart $part) => [
                'part_name' => $part->part_name,
                'part_number' => $part->stockedPart?->part_number ?? $part->spec_compatibility,
                'quantity' => $part->quantity_fitted > 0 ? $part->quantity_fitted : ($part->quantity_allocated > 0 ? $part->quantity_allocated : $part->quantity_needed),
                'selling_price_kobo' => $part->stockedPart?->selling_price_kobo ?? $part->estimateItem?->total_price_kobo ?? 0,
                'status' => $part->status,
            ])
            ->toArray();

        // 2. Snapshot labor and estimate items from Stage 3.2
        $estimate = $job->currentEstimate;
        $servicesRendered = $estimate ? [
            'estimate_reference' => (string) $estimate->version,
            'diagnostic_notes' => $job->diagnostic_notes,
            'items' => $estimate->items->map(fn ($item) => [
                'description' => $item->description,
                'amount_kobo' => $item->total_price_kobo ?? 0,
                'type' => $item->item_type,
            ])->toArray(),
        ] : [];

        // 3. Payment methods summary
        $paymentMethods = [
            'method' => 'bank_transfer',
            'receiving_bank' => $payment->receiving_bank_name,
            'receiving_account' => $payment->receiving_account_number,
            'bank_transaction_id' => $payment->bank_transaction_id,
            'amount_verified_kobo' => $payment->amount_verified_kobo,
            'verified_at' => $payment->verified_at->toIso8601String(),
            'verified_by' => $staff->name,
        ];

        $excessNote = $excessKobo > 0
            ? "Confirmed excess deposit of ₦" . number_format($excessKobo / 100, 2) . " held under customer credit reference {$excessReference}."
            : null;

        $receipt = ServiceReceipt::create([
            'service_job_id' => $job->id,
            'service_payment_id' => $payment->id,
            'receipt_number' => $receiptNumber,
            'issued_by_id' => $staff->id,
            'customer_name' => $job->customer_name,
            'customer_phone' => $job->customer_phone,
            'customer_email' => $job->customer_email,
            'amount_paid_kobo' => $amountPaidKobo,
            'total_service_amount_kobo' => $totalServiceAmountKobo,
            'balance_remaining_kobo' => 0,
            'fitted_parts_snapshot' => $fittedParts,
            'services_rendered_snapshot' => $servicesRendered,
            'payment_methods_summary' => $paymentMethods,
            'excess_credit_note' => $excessNote,
            'status' => ServiceReceipt::STATUS_ISSUED,
            'issued_at' => now(),
        ]);

        ServicePaymentEvent::record(
            serviceJobId: $job->id,
            eventType: ServicePaymentEvent::TYPE_RECEIPT_ISSUED,
            actorId: $staff->id,
            actorRole: $staff->role->name,
            details: [
                'receipt_id' => $receipt->id,
                'receipt_number' => $receiptNumber,
                'amount_paid_kobo' => $amountPaidKobo,
            ],
            servicePaymentId: $payment->id
        );

        return $receipt;
    }

    private function authorizeStaff(User $staff): void
    {
        if (!$staff->hasRole('owner') && !$staff->hasRole('sales')) {
            throw new AuthorizationException('Unauthorized. Only Owner or authorized Sales staff may verify service payments.');
        }
    }
}

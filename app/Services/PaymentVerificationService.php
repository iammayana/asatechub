<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\PaymentVerification;
use App\Models\User;
use App\Operations\OrderExpiryOperation;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PaymentVerificationService
{
    /**
     * Staff independent verification of customer bank transfer.
     *
     * @param int $orderId
     * @param array{
     *     staff_attestation: bool,
     *     receiving_bank_name: string,
     *     receiving_account_number: string,
     *     bank_transaction_id: string,
     *     verified_amount_kobo: int,
     *     staff_note?: string|null
     * } $data
     * @param User $staff
     * @return Order
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function verifyPayment(int $orderId, array $data, User $staff): Order
    {
        // 1. Role Authorization Gate: Owner or authorized Sales only
        $this->authorizeStaff($staff);

        // 2. Explicit Staff Attestation Check
        if (($data['staff_attestation'] ?? false) !== true) {
            throw ValidationException::withMessages([
                'staff_attestation' => ['Staff must explicitly attest that they independently inspected the official receiving bank statement or online portal to verify funds before approving.']
            ]);
        }

        $bankTxId = trim($data['bank_transaction_id'] ?? '');
        if (empty($bankTxId)) {
            throw ValidationException::withMessages([
                'bank_transaction_id' => ['Official bank transaction identifier is required.']
            ]);
        }

        $verifiedAmountKobo = (int) ($data['verified_amount_kobo'] ?? 0);

        // 3. Atomic Verification Transaction with Bounded Retries for Deadlocks
        return DB::transaction(function () use ($orderId, $data, $staff, $bankTxId, $verifiedAmountKobo) {
            $order = Order::where('id', $orderId)->lockForUpdate()->firstOrFail();

            // Idempotency: Already paid order returns immediately without re-processing
            if ($order->payment_status === Order::PAYMENT_PAID) {
                return $order;
            }

            // State Eligibility: Must be in verification_pending
            if ($order->payment_status !== Order::PAYMENT_VERIFICATION_PENDING) {
                throw ValidationException::withMessages([
                    'order' => ["Order must be in 'Verification Pending' status to verify payment. Current status: {$order->payment_status}."]
                ]);
            }

            // Exact Amount Match Check (Strict Zero-Tolerance)
            if ($verifiedAmountKobo !== $order->total_amount_kobo) {
                throw ValidationException::withMessages([
                    'verified_amount_kobo' => [
                        "Verified amount (₦" . number_format($verifiedAmountKobo / 100, 2) .
                        ") does not match payable total (₦" . number_format($order->total_amount_kobo / 100, 2) . "). Use Rejection flow."
                    ]
                ]);
            }

            // Receiving Bank Validation: Option B Order Snapshot vs Legacy Manual Reconciliation
            $staffNote = trim((string) ($data['staff_note'] ?? ''));
            $isLegacy = empty($order->receiving_bank_name) || empty($order->receiving_account_number);
            if (!$isLegacy) {
                if (trim($data['receiving_bank_name'] ?? '') !== trim($order->receiving_bank_name)) {
                    throw ValidationException::withMessages([
                        'receiving_bank_name' => ["Receiving bank ({$data['receiving_bank_name']}) does not match order payment instruction ({$order->receiving_bank_name})."]
                    ]);
                }

                if (trim($data['receiving_account_number'] ?? '') !== trim($order->receiving_account_number)) {
                    throw ValidationException::withMessages([
                        'receiving_account_number' => ['Receiving account number does not match order payment instruction.']
                    ]);
                }
            } else {
                if (empty(trim($data['receiving_bank_name'] ?? ''))) {
                    throw ValidationException::withMessages([
                        'receiving_bank_name' => ['Receiving bank name is required for manual legacy reconciliation.']
                    ]);
                }
                if (empty(trim($data['receiving_account_number'] ?? ''))) {
                    throw ValidationException::withMessages([
                        'receiving_account_number' => ['Receiving account number is required for manual legacy reconciliation.']
                    ]);
                }
                if (empty($staffNote)) {
                    $staffNote = 'Legacy pre-snapshot order payment verified against bank records.';
                }
            }

            // Duplicate Bank Credit Prevention (Pre-check before DB unique index)
            $approvedCreditId = PaymentVerification::buildApprovedCreditIdentifier(
                $data['receiving_bank_name'],
                $data['receiving_account_number'],
                $bankTxId
            );

            $alreadyAllocated = PaymentVerification::where('approved_credit_identifier', $approvedCreditId)
                ->where('action', 'approved')
                ->exists();

            if ($alreadyAllocated) {
                throw ValidationException::withMessages([
                    'bank_transaction_id' => ["Bank transaction reference '{$bankTxId}' has already been credited to another order."]
                ]);
            }

            // Shared Cross-Ledger Bank Credit Claim (Prevents claiming same credit across orders and services)
            \App\Models\BankTransactionClaim::claimCredit(
                claimIdentifier: $approvedCreditId,
                claimableType: 'order',
                claimableId: $order->id,
                reference: $order->reference,
                receivingBank: $data['receiving_bank_name'],
                receivingAccount: $data['receiving_account_number'],
                bankTransactionId: $bankTxId,
                verifiedAmountKobo: $verifiedAmountKobo,
                claimedById: $staff->id
            );

            // Create Payment Verification Record
            PaymentVerification::create([
                'order_id' => $order->id,
                'payment_evidence_id' => $order->latestEvidence?->id,
                'staff_id' => $staff->id,
                'action' => 'approved',
                'receiving_bank_name' => $data['receiving_bank_name'],
                'receiving_account_number' => $data['receiving_account_number'],
                'bank_transaction_id' => $bankTxId,
                'verified_amount_kobo' => $verifiedAmountKobo,
                'approved_credit_identifier' => $approvedCreditId,
                'staff_note' => $staffNote ?: null,
            ]);

            // Transition Order State to Paid and Fulfilment to Processing
            $order->payment_status = Order::PAYMENT_PAID;
            $order->evidence_review_status = Order::EVIDENCE_APPROVED;
            $order->fulfilment_status = Order::FULFILMENT_PROCESSING;
            $order->paid_at = now();
            $order->save();

            // Record Status History
            $order->recordStatusHistory(
                statusType: 'payment',
                from: Order::PAYMENT_VERIFICATION_PENDING,
                to: Order::PAYMENT_PAID,
                actorRole: $staff->role->name,
                customerMessage: 'Payment verified by ASATECHUB. Your order is now processing.',
                internalNote: "Verified by staff {$staff->name} (ID: {$staff->id}). Bank Ref: {$bankTxId}",
                actorId: $staff->id
            );

            // Record Append-Only Audit Log with Mandatory Verified Account & Attestation History
            AuditLog::record(
                action: $isLegacy ? 'legacy_order_payment_reconciled' : 'payment_verified',
                auditable: $order,
                oldValues: ['payment_status' => Order::PAYMENT_VERIFICATION_PENDING],
                newValues: [
                    'payment_status' => Order::PAYMENT_PAID,
                    'reference' => $order->reference,
                    'verified_amount_kobo' => $verifiedAmountKobo,
                    'is_legacy_reconciliation' => $isLegacy,
                    'receiving_bank' => $data['receiving_bank_name'],
                    'receiving_account' => $data['receiving_account_number'],
                    'bank_transaction_id' => $bankTxId,
                    'staff_attestation' => true,
                    'attestation_statement' => 'Staff confirmed funds arrived by independent inspection of bank statements/portal.',
                ],
                userId: $staff->id
            );

            // Record outbox notification and dispatch via afterCommit
            app(OrderNotificationService::class)->notifyPaymentVerified($order);

            return $order;
        }, attempts: 3);
    }

    /**
     * Staff rejection of payment evidence.
     *
     * @param int $orderId
     * @param array{
     *     rejection_reason: string,
     *     staff_note?: string|null
     * } $data
     * @param User $staff
     * @return Order
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function rejectPayment(int $orderId, array $data, User $staff): Order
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
                'rejection_reason' => ['Please choose a valid rejection reason: amount_mismatch, transfer_not_found, receipt_unclear, or wrong_reference.']
            ]);
        }

        return DB::transaction(function () use ($orderId, $data, $staff, $reason) {
            $order = Order::where('id', $orderId)->lockForUpdate()->firstOrFail();

            if ($order->payment_status !== Order::PAYMENT_VERIFICATION_PENDING) {
                throw ValidationException::withMessages([
                    'order' => ['Order is not in verification pending status.']
                ]);
            }

            // Create Rejected Verification Record (approved_credit_identifier is null)
            PaymentVerification::create([
                'order_id' => $order->id,
                'payment_evidence_id' => $order->latestEvidence?->id,
                'staff_id' => $staff->id,
                'action' => 'rejected',
                'receiving_bank_name' => LaunchSetting::get('bank_name') ?? 'ASATECHUB Bank',
                'receiving_account_number' => LaunchSetting::get('account_number') ?? '0000000000',
                'bank_transaction_id' => null,
                'verified_amount_kobo' => 0,
                'rejection_reason' => $reason,
                'approved_credit_identifier' => null, // NULL allows multiple rejections without collision
                'staff_note' => $data['staff_note'] ?? null,
            ]);

            $order->evidence_review_status = Order::EVIDENCE_REJECTED;
            $order->save();

            $order->recordStatusHistory(
                statusType: 'evidence',
                from: Order::EVIDENCE_PENDING,
                to: Order::EVIDENCE_REJECTED,
                actorRole: $staff->role->name,
                customerMessage: "Payment evidence was rejected (Reason: {$reason}).",
                internalNote: $data['staff_note'] ?? "Rejected by {$staff->name}",
                actorId: $staff->id
            );

            // Expiry Check: If past 24-hour deadline, expire and release stock
            if (now()->gte($order->expires_at)) {
                OrderExpiryOperation::execute(
                    $order,
                    actorRole: $staff->role->name,
                    actorId: $staff->id,
                    reasonNote: "Payment evidence rejected after 24h deadline. Reason: {$reason}"
                );
                $order->refresh();
            } else {
                // Revert to awaiting_payment to allow customer to resubmit within remaining window
                $order->payment_status = Order::PAYMENT_AWAITING_PAYMENT;
                $order->save();
            }

            // Record Audit Log
            AuditLog::record(
                action: 'payment_rejected',
                auditable: $order,
                oldValues: ['payment_status' => Order::PAYMENT_VERIFICATION_PENDING],
                newValues: [
                    'payment_status' => $order->payment_status,
                    'reference' => $order->reference,
                    'rejection_reason' => $reason,
                    'staff_note' => $data['staff_note'] ?? null,
                ],
                userId: $staff->id
            );

            // Record outbox notification and dispatch via afterCommit
            app(OrderNotificationService::class)->notifyEvidenceRejected($order, $reason);

            return $order;
        }, attempts: 3);
    }

    /**
     * Server-side role authorization check.
     * Only Owner and Sales staff are permitted.
     */
    private function authorizeStaff(User $staff): void
    {
        if (!$staff->hasRole('owner') && !$staff->hasRole('sales')) {
            throw new AuthorizationException('Unauthorized. Only Owner or authorized Sales staff may verify payments.');
        }
    }
}

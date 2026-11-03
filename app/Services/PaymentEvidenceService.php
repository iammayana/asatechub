<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Order;
use App\Models\PaymentEvidence;
use App\Operations\OrderExpiryOperation;
use App\Support\GuestTokenManager;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class PaymentEvidenceService
{
    /**
     * Submit payment evidence for an order.
     *
     * @param int $orderId
     * @param array{
     *     transfer_reference: string,
     *     amount_declared_kobo: int,
     *     raw_guest_token?: string|null
     * } $data
     * @param UploadedFile|null $file
     * @return PaymentEvidence
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function submitEvidence(int $orderId, array $data, ?UploadedFile $file = null): PaymentEvidence
    {
        $order = Order::findOrFail($orderId);

        // 1. Authorize Order Ownership
        $this->authorizeAccess($order, $data['raw_guest_token'] ?? null);

        // 2. Pre-check: If 24h deadline has elapsed, commit expiry in an independent transaction before throwing
        if ($order->payment_status === Order::PAYMENT_AWAITING_PAYMENT && now()->gte($order->expires_at)) {
            OrderExpiryOperation::execute($order->id, 'system', null, 'Order auto-expired on late evidence submission pre-check.');
            throw ValidationException::withMessages([
                'evidence' => ['The 24-hour payment deadline has expired. Reserved stock has been released.']
            ]);
        }

        // 3. Validate Inputs
        $transferRef = trim($data['transfer_reference'] ?? '');
        if (empty($transferRef)) {
            throw ValidationException::withMessages([
                'transfer_reference' => ['Transfer reference or narration is required.']
            ]);
        }

        $amountDeclaredKobo = (int) ($data['amount_declared_kobo'] ?? 0);
        if ($amountDeclaredKobo <= 0) {
            throw ValidationException::withMessages([
                'amount_declared_kobo' => ['Declared amount must be a positive number.']
            ]);
        }

        // 4. File Validation (5MB provisional limit & binary MIME inspection)
        $uploadedPath = null;
        $mime = null;
        $size = null;

        if ($file) {
            $size = $file->getSize();
            if ($size > 5 * 1024 * 1024) {
                throw ValidationException::withMessages([
                    'receipt_file' => ['Receipt file exceeds the provisional 5MB technical limit.']
                ]);
            }

            $mime = $file->getMimeType();
            if (!in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true)) {
                throw ValidationException::withMessages([
                    'receipt_file' => ['File must be a valid JPG, PNG, or PDF document.']
                ]);
            }

            // Store in private disk (outside public directory)
            $uploadedPath = $file->store("payment_evidence/{$order->id}", 'private');
        }

        // 5. Database Transaction with Orphaned File Cleanup Guard & Expiry Finalization
        $expiredDuringUpload = false;
        try {
            $evidence = DB::transaction(function () use (
                $order,
                $transferRef,
                $amountDeclaredKobo,
                $uploadedPath,
                $mime,
                $size,
                &$expiredDuringUpload
            ) {
                $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->firstOrFail();

                // If the 24-hour window passed during file upload/handling
                if ($lockedOrder->payment_status === Order::PAYMENT_AWAITING_PAYMENT && now()->gte($lockedOrder->expires_at)) {
                    $expiredDuringUpload = true;
                    return null;
                }

                // State Guards
                if ($lockedOrder->payment_status === Order::PAYMENT_PAID) {
                    throw ValidationException::withMessages([
                        'evidence' => ['This order is already marked Paid.']
                    ]);
                }

                if ($lockedOrder->payment_status === Order::PAYMENT_EXPIRED) {
                    throw ValidationException::withMessages([
                        'evidence' => ['This order has expired and cannot accept payment evidence.']
                    ]);
                }

                if ($lockedOrder->evidence_review_status === Order::EVIDENCE_PENDING) {
                    throw ValidationException::withMessages([
                        'evidence' => ['Payment evidence is currently pending staff review.']
                    ]);
                }

                $fromPaymentStatus = $lockedOrder->payment_status;
                $fromEvidenceStatus = $lockedOrder->evidence_review_status;

                // Mark previous evidence as superseded
                PaymentEvidence::where('order_id', $lockedOrder->id)->update(['is_latest' => false]);

                // Record new payment evidence
                $evidence = PaymentEvidence::create([
                    'order_id' => $lockedOrder->id,
                    'transfer_reference' => $transferRef,
                    'amount_declared_kobo' => $amountDeclaredKobo,
                    'receipt_file_path' => $uploadedPath,
                    'receipt_file_mime' => $mime,
                    'receipt_file_size' => $size,
                    'is_latest' => true,
                ]);

                // Transition order state (pauses auto-expiry)
                $lockedOrder->payment_status = Order::PAYMENT_VERIFICATION_PENDING;
                $lockedOrder->evidence_review_status = Order::EVIDENCE_PENDING;
                $lockedOrder->save();

                // Record status history
                $lockedOrder->recordStatusHistory(
                    statusType: 'evidence',
                    from: $fromEvidenceStatus,
                    to: Order::EVIDENCE_PENDING,
                    actorRole: auth()->check() ? 'customer' : 'guest',
                    customerMessage: 'Payment evidence submitted. Verification pending by ASATECHUB staff.',
                    internalNote: "Customer submitted transfer narration: {$transferRef}"
                );

                // Append-only audit log
                AuditLog::record(
                    action: 'payment_evidence_submitted',
                    auditable: $lockedOrder,
                    oldValues: [
                        'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
                        'evidence_status' => Order::EVIDENCE_NONE,
                    ],
                    newValues: [
                        'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
                        'evidence_status' => Order::EVIDENCE_PENDING,
                        'reference' => $lockedOrder->reference,
                        'transfer_reference' => $transferRef,
                        'amount_declared_kobo' => $amountDeclaredKobo,
                        'has_receipt_file' => (bool) $uploadedPath,
                    ],
                    userId: auth()->id()
                );

                // Record outbox notification for authorized staff and dispatch via afterCommit
                app(OrderNotificationService::class)->notifyEvidenceSubmitted($lockedOrder, $evidence);

                return $evidence;
            }, attempts: 3);

            if ($expiredDuringUpload) {
                // Finalize and commit expiry in its own dedicated transaction
                OrderExpiryOperation::execute($order->id, 'system', null, 'Order auto-expired on late evidence upload window lapse.');
                if ($uploadedPath && Storage::disk('private')->exists($uploadedPath)) {
                    Storage::disk('private')->delete($uploadedPath);
                }
                throw ValidationException::withMessages([
                    'evidence' => ['The 24-hour payment deadline has expired. Reserved stock has been released.']
                ]);
            }

            return $evidence;
        } catch (\Throwable $e) {
            // Guarantee: delete orphaned file from private disk if transaction fails
            if ($uploadedPath && Storage::disk('private')->exists($uploadedPath)) {
                Storage::disk('private')->delete($uploadedPath);
            }

            throw $e;
        }
    }

    /**
     * Authorizes access to the order by user account or cryptographic guest token.
     */
    private function authorizeAccess(Order $order, ?string $rawGuestToken): void
    {
        // Authenticated user check
        if (auth()->check() && $order->user_id !== null) {
            if ($order->user_id === auth()->id()) {
                return;
            }
        }

        // Guest token check
        if (!empty($rawGuestToken) && !empty($order->guest_token_hash)) {
            if (GuestTokenManager::verifyToken($rawGuestToken, $order->guest_token_hash)) {
                return;
            }
        }

        throw new AuthorizationException('Unauthorized: You do not have permission to submit evidence for this order.');
    }
}

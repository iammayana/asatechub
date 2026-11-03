<?php

declare(strict_types=1);

namespace App\Services;

use App\Jobs\SendOrderNotificationJob;
use App\Models\Order;
use App\Models\OrderNotification;
use App\Models\PaymentEvidence;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderNotificationService
{
    /**
     * Notify customer that order was placed and is awaiting manual bank transfer.
     */
    public function notifyOrderPlaced(Order $order): ?OrderNotification
    {
        $idempotencyKey = "order_{$order->id}_placed";

        return $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_ORDER_PLACED,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: $idempotencyKey,
            metadata: [
                'reference' => $order->reference,
                'total_amount_kobo' => $order->total_amount_kobo,
                'expires_at' => $order->expires_at?->toIso8601String(),
            ]
        );
    }

    /**
     * Notify authorized staff (Owner/Sales) that payment evidence has been submitted.
     * Technician is strictly excluded (AGENTS.md §4).
     *
     * @return OrderNotification[]
     */
    public function notifyEvidenceSubmitted(Order $order, ?PaymentEvidence $evidence = null): array
    {
        $evidenceModel = $evidence ?? $order->latestEvidence;
        $evidenceId = $evidenceModel?->id ?? 'unknown';

        // Retrieve active Owner and Sales staff
        $staffUsers = User::whereHas('role', function ($query) {
            $query->whereIn('name', ['owner', 'sales']);
        })->where('is_active', true)->get();

        $notifications = [];

        if ($staffUsers->isNotEmpty()) {
            foreach ($staffUsers as $staff) {
                $idempotencyKey = "order_{$order->id}_evidence_{$evidenceId}_staff_{$staff->id}";
                $notif = $this->recordAndDispatch(
                    order: $order,
                    type: OrderNotification::TYPE_EVIDENCE_SUBMITTED,
                    recipientEmail: $staff->email,
                    recipientRole: $staff->role?->name ?? 'staff',
                    idempotencyKey: $idempotencyKey,
                    metadata: [
                        'reference' => $order->reference,
                        'evidence_id' => $evidenceModel?->id,
                        'transfer_reference' => $evidenceModel?->transfer_reference,
                        'amount_declared_kobo' => $evidenceModel?->amount_declared_kobo,
                    ]
                );

                if ($notif) {
                    $notifications[] = $notif;
                }
            }
        } else {
            // Fallback to configured administrative notification address
            $adminEmail = config('mail.from.address', 'admin@asatechub.com');
            $idempotencyKey = "order_{$order->id}_evidence_{$evidenceId}_staff_admin";
            $notif = $this->recordAndDispatch(
                order: $order,
                type: OrderNotification::TYPE_EVIDENCE_SUBMITTED,
                recipientEmail: $adminEmail,
                recipientRole: 'owner',
                idempotencyKey: $idempotencyKey,
                metadata: [
                    'reference' => $order->reference,
                    'evidence_id' => $evidenceModel?->id,
                    'transfer_reference' => $evidenceModel?->transfer_reference,
                ]
            );

            if ($notif) {
                $notifications[] = $notif;
            }
        }

        return $notifications;
    }

    /**
     * Notify customer that payment evidence could not be verified (rejected).
     */
    public function notifyEvidenceRejected(Order $order, string $reason): ?OrderNotification
    {
        $evidenceId = $order->latestEvidence?->id ?? 'ev' . time();
        $idempotencyKey = "order_{$order->id}_rejected_{$evidenceId}";

        return $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_EVIDENCE_REJECTED,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: $idempotencyKey,
            metadata: [
                'reference' => $order->reference,
                'reason' => $reason,
            ]
        );
    }

    /**
     * Notify customer that payment was verified and receipt is ready.
     */
    public function notifyPaymentVerified(Order $order): ?OrderNotification
    {
        $idempotencyKey = "order_{$order->id}_payment_verified";

        return $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_PAYMENT_VERIFIED,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: $idempotencyKey,
            metadata: [
                'reference' => $order->reference,
                'total_amount_kobo' => $order->total_amount_kobo,
            ]
        );
    }

    /**
     * Notify customer that order has expired and reserved stock has been released.
     */
    public function notifyOrderExpired(Order $order): ?OrderNotification
    {
        $idempotencyKey = "order_{$order->id}_expired";

        return $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_ORDER_EXPIRED,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: $idempotencyKey,
            metadata: [
                'reference' => $order->reference,
            ]
        );
    }

    /**
     * Notify customer that order has been cancelled and reserved stock released.
     */
    public function notifyOrderCancelled(Order $order): ?OrderNotification
    {
        $idempotencyKey = "order_{$order->id}_cancelled";

        return $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_ORDER_CANCELLED,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: $idempotencyKey,
            metadata: [
                'reference' => $order->reference,
                'cancellation_reason' => $order->cancellation_reason,
            ]
        );
    }

    /**
     * Notify customer that order cancellation request is submitted and under review.
     */
    public function notifyCancellationRequested(Order $order): ?OrderNotification
    {
        $idempotencyKey = "order_{$order->id}_cancellation_requested";

        return $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_CANCELLATION_REQUESTED,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: $idempotencyKey,
            metadata: [
                'reference' => $order->reference,
                'cancellation_request_reason' => $order->cancellation_request_reason,
            ]
        );
    }

    /**
     * Atomically records notification in outbox table and schedules dispatch after transaction commits.
     */
    protected function recordAndDispatch(
        Order $order,
        string $type,
        string $recipientEmail,
        ?string $recipientRole,
        string $idempotencyKey,
        array $metadata = []
    ): ?OrderNotification {
        if (empty($recipientEmail)) {
            Log::warning("Skipping notification [{$type}] for order {$order->reference}: recipient email is empty.");
            return null;
        }

        // Check if notification with this idempotency key already exists
        $existing = OrderNotification::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        $notification = OrderNotification::create([
            'order_id' => $order->id,
            'notification_type' => $type,
            'channel' => OrderNotification::CHANNEL_EMAIL,
            'recipient_role' => $recipientRole,
            'recipient_email' => $recipientEmail,
            'status' => OrderNotification::STATUS_PENDING,
            'idempotency_key' => $idempotencyKey,
            'metadata' => $metadata,
        ]);

        // Guarantee: Job is only queued after the enclosing database transaction successfully commits
        DB::afterCommit(function () use ($notification) {
            $notification->update(['status' => OrderNotification::STATUS_QUEUED]);
            SendOrderNotificationJob::dispatch($notification->id);
        });

        return $notification;
    }
}

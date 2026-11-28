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

    public function notifyOrderShipped(Order $order, ?string $customerMessage = null): ?OrderNotification
    {
        $eventStamp = $order->dispatched_at?->timestamp ?? time();
        $idempotencyKey = "order_{$order->id}_shipped_{$eventStamp}_c{$order->redelivery_count}";

        return $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_ORDER_SHIPPED,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: $idempotencyKey,
            metadata: [
                'reference' => $order->reference,
                'courier_name' => $order->courier_name,
                'courier_tracking_reference' => $order->courier_tracking_reference,
                'promised_eta' => $order->promised_eta?->format('d M Y, H:i WAT'),
                'customer_message' => $customerMessage,
                'is_redelivery' => $order->fulfilment_cycle === 'redelivery',
            ]
        );
    }

    public function notifyOrderDelayed(Order $order, ?string $delayReasonLabel = null): ?OrderNotification
    {
        $eventStamp = $order->delayed_at?->timestamp ?? time();
        $idempotencyKey = "order_{$order->id}_delayed_{$eventStamp}";

        return $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_ORDER_DELAYED,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: $idempotencyKey,
            metadata: [
                'reference' => $order->reference,
                'delay_reason' => $delayReasonLabel ?? $order->delay_reason,
                'delay_new_eta' => $order->delay_new_eta?->format('d M Y, H:i WAT'),
                'delay_customer_message' => $order->delay_customer_message,
            ]
        );
    }

    public function notifyDeliveryFailedAttempt(Order $order, string $failureReason, string $nextAttemptEta, string $customerMessage): ?OrderNotification
    {
        $idempotencyKey = "order_{$order->id}_failed_attempt_{$order->failed_attempts_count}_" . time();

        return $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_DELIVERY_FAILED_ATTEMPT,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: $idempotencyKey,
            metadata: [
                'reference' => $order->reference,
                'failure_reason' => $failureReason,
                'next_attempt_eta' => $nextAttemptEta,
                'customer_message' => $customerMessage,
            ]
        );
    }

    public function notifyOrderDelivered(Order $order, ?string $receivedBy = null): ?OrderNotification
    {
        $eventStamp = $order->delivered_at?->timestamp ?? time();
        $idempotencyKey = "order_{$order->id}_delivered_{$eventStamp}";

        return $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_ORDER_DELIVERED,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: $idempotencyKey,
            metadata: [
                'reference' => $order->reference,
                'delivered_at' => $order->delivered_at?->format('d M Y, H:i WAT'),
                'received_by_name' => $receivedBy ?? $order->received_by_name,
            ]
        );
    }

    /**
     * Notify Owner & Sales (never Technician) when a delivery problem is submitted, plus customer acknowledgement.
     *
     * @return OrderNotification[]
     */
    public function notifyDeliveryProblemReported(Order $order, \App\Models\DeliveryProblem $problem): array
    {
        $notifications = [];

        // 1. Customer acknowledgement email
        $cust = $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_DELIVERY_PROBLEM_REPORTED,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: "problem_{$problem->id}_reported_customer",
            metadata: [
                'reference' => $order->reference,
                'problem_reference' => $problem->reference,
                'problem_type' => $problem->problem_type_label,
                'recipient_scope' => 'customer',
            ]
        );
        if ($cust) {
            $notifications[] = $cust;
        }

        // 2. Staff Owner & Sales notification (Technician strictly excluded)
        $staffUsers = User::whereHas('role', function ($query) {
            $query->whereIn('name', ['owner', 'sales']);
        })->where('is_active', true)->get();

        foreach ($staffUsers as $staff) {
            $notif = $this->recordAndDispatch(
                order: $order,
                type: OrderNotification::TYPE_DELIVERY_PROBLEM_REPORTED,
                recipientEmail: $staff->email,
                recipientRole: $staff->role?->name ?? 'staff',
                idempotencyKey: "problem_{$problem->id}_reported_staff_{$staff->id}",
                metadata: [
                    'reference' => $order->reference,
                    'problem_reference' => $problem->reference,
                    'problem_type' => $problem->problem_type_label,
                    'recipient_scope' => 'staff',
                ]
            );
            if ($notif) {
                $notifications[] = $notif;
            }
        }

        return $notifications;
    }

    public function notifyDeliveryProblemTriaged(Order $order, \App\Models\DeliveryProblem $problem): ?OrderNotification
    {
        $stamp = $problem->triaged_at?->timestamp ?? $problem->resolved_at?->timestamp ?? time();
        $idempotencyKey = "problem_{$problem->id}_triaged_{$problem->status}_{$stamp}";

        return $this->recordAndDispatch(
            order: $order,
            type: OrderNotification::TYPE_DELIVERY_PROBLEM_TRIAGED,
            recipientEmail: $order->customer_email,
            recipientRole: 'customer',
            idempotencyKey: $idempotencyKey,
            metadata: [
                'reference' => $order->reference,
                'problem_reference' => $problem->reference,
                'triage_decision' => $problem->triage_decision,
                'status' => $problem->status,
                'customer_resolution_note' => $problem->customer_resolution_note,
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

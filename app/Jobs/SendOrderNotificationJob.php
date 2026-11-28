<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\Orders\CancellationRequestedMailable;
use App\Mail\Orders\FulfilmentEventMailable;
use App\Mail\Orders\OrderCancelledMailable;
use App\Mail\Orders\OrderExpiredMailable;
use App\Mail\Orders\OrderPlacedMailable;
use App\Mail\Orders\PaymentEvidenceRejectedMailable;
use App\Mail\Orders\PaymentEvidenceSubmittedStaffMailable;
use App\Mail\Orders\PaymentVerifiedMailable;
use App\Models\OrderNotification;
use App\Models\PaymentEvidence;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendOrderNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = OrderNotification::MAX_RETRIES;

    public function __construct(
        public int $notificationId
    ) {}

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(): void
    {
        // 1. Atomic lease acquisition within transaction
        // Concurrency Guard: Prevents multiple workers from sending the same notification simultaneously
        $notification = DB::transaction(function () {
            $record = OrderNotification::where('id', $this->notificationId)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                return null;
            }

            // Already sent: avoid duplicate transmission
            if ($record->status === OrderNotification::STATUS_SENT) {
                return null;
            }

            // If terminal failure was recorded: do not re-process
            if ($record->status === OrderNotification::STATUS_FAILED_TERMINAL) {
                return null;
            }

            // If another worker claimed this within the unexpired lease, skip
            if ($record->status === OrderNotification::STATUS_PROCESSING && $record->claimed_at) {
                $isExpired = $record->claimed_at->addMinutes(OrderNotification::CLAIM_TIMEOUT_MINUTES)->isPast();
                if (!$isExpired) {
                    return null;
                }
            }

            $record->status = OrderNotification::STATUS_PROCESSING;
            $record->claimed_at = now();
            $record->claimed_by = gethostname() . ':' . getmypid();
            $record->save();

            return $record;
        });

        if (!$notification) {
            return;
        }

        $order = $notification->order;
        if (!$order) {
            $notification->update([
                'status' => OrderNotification::STATUS_FAILED_TERMINAL,
                'last_error' => 'Associated order record not found in database.',
                'claimed_at' => null,
                'claimed_by' => null,
            ]);
            return;
        }

        try {
            $mailable = match ($notification->notification_type) {
                OrderNotification::TYPE_ORDER_PLACED => new OrderPlacedMailable($order),
                OrderNotification::TYPE_EVIDENCE_SUBMITTED => new PaymentEvidenceSubmittedStaffMailable(
                    $order,
                    isset($notification->metadata['evidence_id'])
                        ? PaymentEvidence::find($notification->metadata['evidence_id'])
                        : $order->latestEvidence
                ),
                OrderNotification::TYPE_EVIDENCE_REJECTED => new PaymentEvidenceRejectedMailable(
                    $order,
                    (string) ($notification->metadata['reason'] ?? 'unspecified')
                ),
                OrderNotification::TYPE_PAYMENT_VERIFIED => new PaymentVerifiedMailable($order),
                OrderNotification::TYPE_ORDER_EXPIRED => new OrderExpiredMailable($order),
                OrderNotification::TYPE_ORDER_CANCELLED => new OrderCancelledMailable($order),
                OrderNotification::TYPE_CANCELLATION_REQUESTED => new CancellationRequestedMailable($order),
                OrderNotification::TYPE_ORDER_SHIPPED,
                OrderNotification::TYPE_ORDER_DELAYED,
                OrderNotification::TYPE_ORDER_DELIVERED,
                OrderNotification::TYPE_DELIVERY_FAILED_ATTEMPT,
                OrderNotification::TYPE_DELIVERY_PROBLEM_REPORTED,
                OrderNotification::TYPE_DELIVERY_PROBLEM_TRIAGED => new FulfilmentEventMailable(
                    $order,
                    $notification->notification_type,
                    $notification->metadata ?? []
                ),
                default => throw new \InvalidArgumentException("Unknown order notification type: {$notification->notification_type}")
            };

            // Dispatch mail via configured safe mailer (log / array in local/testing)
            Mail::to($notification->recipient_email)->send($mailable);

            // Record successful mail transport acceptance in outbox
            $notification->update([
                'status' => OrderNotification::STATUS_SENT,
                'sent_at' => now(),
                'claimed_at' => null,
                'claimed_by' => null,
                'last_error' => null,
            ]);
        } catch (Throwable $e) {
            $notification->increment('attempts');
            $isFinalAttempt = $notification->attempts >= $this->tries;

            $safeError = $this->sanitizeError($e->getMessage());

            $notification->update([
                'status' => $isFinalAttempt
                    ? OrderNotification::STATUS_FAILED_TERMINAL
                    : OrderNotification::STATUS_FAILED_RETRYABLE,
                'last_error' => $safeError,
                'claimed_at' => null,
                'claimed_by' => null,
            ]);

            Log::error("Failed to send order notification #{$notification->id}: {$safeError}", [
                'order_reference' => $order->reference,
                'notification_type' => $notification->notification_type,
                'recipient' => $notification->recipient_email,
                'attempts' => $notification->attempts,
                'is_terminal' => $isFinalAttempt,
            ]);

            // Re-throw so Laravel's queue worker records failure and manages retry backoff
            throw $e;
        }
    }

    /**
     * Sanitizes error message to prevent leaking sensitive tokens, bank accounts, or credentials.
     */
    private function sanitizeError(string $message): string
    {
        // Redact potential 10-digit bank account numbers
        $message = preg_replace('/\b\d{10}\b/', '••••••••••', $message) ?? $message;
        // Redact 64-character hexadecimal guest tokens
        $message = preg_replace('/\b[a-f0-9]{64}\b/i', '[REDACTED_TOKEN]', $message) ?? $message;
        // Strip line breaks that could disrupt structured log parsing
        $message = str_replace(["\r", "\n"], ' ', $message);

        return substr($message, 0, 1000);
    }
}

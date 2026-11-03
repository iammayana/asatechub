<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SendOrderNotificationJob;
use App\Models\OrderNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RecoverOrderNotificationsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'orders:recover-notifications
                            {--stale=5 : Minutes before pending or queued notifications are considered stale}
                            {--limit=50 : Maximum number of notifications to recover per batch}';

    /**
     * The console command description.
     */
    protected $description = 'Recover unqueued, stranded, or abandoned order notifications from the outbox';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $staleMinutes = (int) $this->option('stale');
        $limit = (int) $this->option('limit');

        $cutoff = now()->subMinutes($staleMinutes);
        $claimCutoff = now()->subMinutes(OrderNotification::CLAIM_TIMEOUT_MINUTES);

        // Scan candidate notifications requiring recovery
        $candidates = OrderNotification::query()
            ->where(function ($query) use ($cutoff, $claimCutoff) {
                // 1. Pending or queued but never picked up within stale window
                $query->whereIn('status', [
                    OrderNotification::STATUS_PENDING,
                    OrderNotification::STATUS_QUEUED,
                ])->where('created_at', '<=', $cutoff)
                // 2. Retryable failures that have not exhausted retry budget
                ->orWhere(function ($q2) {
                    $q2->where('status', OrderNotification::STATUS_FAILED_RETRYABLE)
                       ->where('attempts', '<', OrderNotification::MAX_RETRIES);
                })
                // 3. Processing records whose worker lease has expired (worker crash)
                ->orWhere(function ($q3) use ($claimCutoff) {
                    $q3->where('status', OrderNotification::STATUS_PROCESSING)
                       ->where('claimed_at', '<=', $claimCutoff);
                });
            })
            ->where('status', '!=', OrderNotification::STATUS_SENT)
            ->where('status', '!=', OrderNotification::STATUS_FAILED_TERMINAL)
            ->orderBy('id', 'asc')
            ->limit($limit)
            ->get();

        if ($candidates->isEmpty()) {
            $this->info('No stranded or abandoned notifications require recovery.');
            return self::SUCCESS;
        }

        $recoveredCount = 0;

        foreach ($candidates as $candidate) {
            // Atomic lease acquisition within transaction
            $requeued = DB::transaction(function () use ($candidate) {
                $locked = OrderNotification::where('id', $candidate->id)
                    ->lockForUpdate()
                    ->first();

                if (!$locked) {
                    return false;
                }

                // Guard: Do not re-process terminal or already sent records
                if ($locked->status === OrderNotification::STATUS_SENT ||
                    $locked->status === OrderNotification::STATUS_FAILED_TERMINAL) {
                    return false;
                }

                // If currently processing and lease has NOT expired, skip
                if ($locked->status === OrderNotification::STATUS_PROCESSING && $locked->claimed_at) {
                    $isExpired = $locked->claimed_at->addMinutes(OrderNotification::CLAIM_TIMEOUT_MINUTES)->isPast();
                    if (!$isExpired) {
                        return false;
                    }
                }

                // Transition back to queued
                $locked->status = OrderNotification::STATUS_QUEUED;
                $locked->claimed_at = null;
                $locked->claimed_by = null;
                $locked->save();

                return true;
            });

            if ($requeued) {
                SendOrderNotificationJob::dispatch($candidate->id);
                $recoveredCount++;

                Log::info("Recovered stranded order notification #{$candidate->id} ({$candidate->notification_type}) for order ID {$candidate->order_id}");
            }
        }

        $this->info("Successfully recovered and requeued {$recoveredCount} notification(s).");
        return self::SUCCESS;
    }
}

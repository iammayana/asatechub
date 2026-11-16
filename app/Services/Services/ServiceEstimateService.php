<?php

declare(strict_types=1);

namespace App\Services\Services;

use App\Mail\ServiceEstimateSentMail;
use App\Models\AuditLog;
use App\Models\ServiceEstimate;
use App\Models\ServiceEstimateItem;
use App\Models\ServiceJob;
use App\Models\ServiceJobStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class ServiceEstimateService
{
    public function __construct(
        protected ServiceFeeAssessmentService $feeAssessmentService
    ) {}

    /**
     * Create a draft estimate (initial or supplementary) with concurrency-safe pessimistic locking.
     */
    public function createDraftEstimate(ServiceJob $job, array $data, User $staff): ServiceEstimate
    {
        return DB::transaction(function () use ($job, $data, $staff) {
            // Pessimistic lock on the parent job ensures sequential version allocation without collisions
            $lockedJob = ServiceJob::where('id', $job->id)->lockForUpdate()->firstOrFail();

            $nextVersion = ((int) $lockedJob->estimates()->max('version')) + 1;
            $estimateType = $nextVersion === 1 ? ServiceEstimate::TYPE_INITIAL : ServiceEstimate::TYPE_SUPPLEMENTARY;

            // If supplementary, ensure initial estimate was approved
            if ($estimateType === ServiceEstimate::TYPE_SUPPLEMENTARY) {
                $hasApprovedInitial = $lockedJob->estimates()
                    ->where('version', 1)
                    ->where('status', ServiceEstimate::STATUS_APPROVED)
                    ->exists();

                if (!$hasApprovedInitial) {
                    throw ValidationException::withMessages([
                        'version' => ['Cannot create a supplementary estimate without an approved initial estimate.'],
                    ]);
                }
            }

            // Calculate parts and labour subtotals from integer kobo line items
            $partsSubtotal = 0;
            $labourSubtotal = 0;
            $itemsToCreate = [];

            foreach ($data['items'] as $item) {
                $qty = (int) ($item['quantity'] ?? 1);
                $unitPriceKobo = (int) $item['unit_price_kobo'];
                $lineTotalKobo = $qty * $unitPriceKobo;

                if ($item['item_type'] === ServiceEstimateItem::TYPE_PART) {
                    $partsSubtotal += $lineTotalKobo;
                } else {
                    $labourSubtotal += $lineTotalKobo;
                }

                $itemsToCreate[] = [
                    'item_type' => $item['item_type'],
                    'description' => $item['description'],
                    'quantity' => $qty,
                    'unit_price_kobo' => $unitPriceKobo,
                    'total_price_kobo' => $lineTotalKobo,
                    'is_absorbed_diagnosis' => (bool) ($item['is_absorbed_diagnosis'] ?? false),
                ];
            }

            // DEC-02 absorption: check disclosed diagnosis fee from intake custody
            $absorbedFeeKobo = (int) ($lockedJob->intake?->disclosed_fee_kobo ?? 0);
            $totalPayableKobo = $partsSubtotal + $labourSubtotal;

            $estimate = ServiceEstimate::create([
                'service_job_id' => $lockedJob->id,
                'created_by_id' => $staff->id,
                'version' => $nextVersion,
                'estimate_type' => $estimateType,
                'parts_subtotal_kobo' => $partsSubtotal,
                'labour_subtotal_kobo' => $labourSubtotal,
                'absorbed_diagnosis_fee_kobo' => $absorbedFeeKobo,
                'total_payable_kobo' => $totalPayableKobo,
                'status' => ServiceEstimate::STATUS_DRAFT,
                'valid_until' => $data['valid_until'] ?? null,
                'notes_to_customer' => $data['notes_to_customer'] ?? null,
            ]);

            foreach ($itemsToCreate as $itemData) {
                $itemData['service_estimate_id'] = $estimate->id;
                ServiceEstimateItem::create($itemData);
            }

            AuditLog::create([
                'user_id' => $staff->id,
                'action' => 'service.estimate.draft_created',
                'auditable_type' => ServiceEstimate::class,
                'auditable_id' => $estimate->id,
                'new_values' => [
                    'reference' => $lockedJob->reference,
                    'version' => $nextVersion,
                    'estimate_type' => $estimateType,
                    'total_payable_kobo' => $totalPayableKobo,
                ],
            ]);

            return $estimate->load('items');
        });
    }

    /**
     * Send estimate to customer with secure, expiring, hashed decision token.
     */
    public function sendEstimate(ServiceEstimate $estimate, User $staff): array
    {
        // Only Owner or Sales can dispatch estimates to customers
        if (!$staff->isOwner() && !$staff->isSales()) {
            abort(403, 'Technicians are not authorized to send customer estimates.');
        }

        if ($estimate->status !== ServiceEstimate::STATUS_DRAFT) {
            throw ValidationException::withMessages([
                'status' => ["Cannot send estimate in '{$estimate->status}' status."],
            ]);
        }

        return DB::transaction(function () use ($estimate, $staff) {
            $job = $estimate->serviceJob()->lockForUpdate()->firstOrFail();

            // Generate cryptographically secure random token (32 bytes = 64 hex chars)
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);

            $expiresAt = $estimate->valid_until !== null
                ? $estimate->valid_until->endOfDay()
                : now()->addDays(7);

            $estimate->update([
                'status' => ServiceEstimate::STATUS_SENT,
                'decision_token_hash' => $tokenHash,
                'decision_token_expires_at' => $expiresAt,
                'sent_at' => now(),
                'sent_by_id' => $staff->id,
            ]);

            $previousStatus = $job->status;
            $job->status = ServiceJob::STATUS_ESTIMATE_SENT;
            $job->save();

            ServiceJobStatusHistory::create([
                'service_job_id' => $job->id,
                'from_status' => $previousStatus,
                'to_status' => ServiceJob::STATUS_ESTIMATE_SENT,
                'actor_id' => $staff->id,
                'reason' => "Repair estimate v{$estimate->version} sent to customer.",
                'metadata' => [
                    'version' => $estimate->version,
                    'total_payable_kobo' => $estimate->total_payable_kobo,
                ],
            ]);

            AuditLog::create([
                'user_id' => $staff->id,
                'action' => 'service.estimate.sent',
                'auditable_type' => ServiceEstimate::class,
                'auditable_id' => $estimate->id,
                'new_values' => [
                    'reference' => $job->reference,
                    'version' => $estimate->version,
                    'expires_at' => $expiresAt->toIso8601String(),
                ],
            ]);

            // Dispatch customer email with review URL
            Mail::to($job->customer_email)->send(new ServiceEstimateSentMail($job, $estimate, $rawToken));

            return [
                'estimate' => $estimate,
                'raw_token' => $rawToken,
            ];
        });
    }

    /**
     * Retrieve estimate using raw URL token by matching its SHA-256 hash.
     */
    public function getEstimateByRawToken(string $rawToken): ?ServiceEstimate
    {
        $tokenHash = hash('sha256', $rawToken);

        return ServiceEstimate::with([
            'items',
            'serviceJob.intake',
            'serviceJob.diagnosis',
            'createdBy',
        ])
        ->where('decision_token_hash', $tokenHash)
        ->first();
    }

    /**
     * Process customer approval atomically with single-use consumption and replay protection.
     */
    public function approveEstimate(string $rawToken, array $metadata = []): ServiceEstimate
    {
        $tokenHash = hash('sha256', $rawToken);
        $estimate = ServiceEstimate::where('decision_token_hash', $tokenHash)->firstOrFail();

        if ($estimate->isDecided()) {
            throw ValidationException::withMessages([
                'decision' => ['This estimate has already been decided and cannot be processed again.'],
            ]);
        }

        if ($estimate->isExpired()) {
            throw ValidationException::withMessages([
                'decision' => ['This estimate decision link has expired. Please contact ASATECHUB for a renewed quotation.'],
            ]);
        }

        return DB::transaction(function () use ($estimate, $metadata) {
            // Atomic conditional update ensures single-use and prevents concurrent double-decisions
            $affected = ServiceEstimate::where('id', $estimate->id)
                ->where('status', ServiceEstimate::STATUS_SENT)
                ->whereNull('decision_consumed_at')
                ->update([
                    'status' => ServiceEstimate::STATUS_APPROVED,
                    'decision_consumed_at' => now(),
                    'customer_decision_at' => now(),
                    'decision_ip_address' => $metadata['ip'] ?? request()->ip(),
                    'decision_user_agent' => $metadata['user_agent'] ?? request()->userAgent(),
                ]);

            if ($affected === 0) {
                throw ValidationException::withMessages([
                    'decision' => ['Could not process estimate approval: decision already recorded or invalid state.'],
                ]);
            }

            $estimate->refresh();
            $job = $estimate->serviceJob()->lockForUpdate()->firstOrFail();

            $previousStatus = $job->status;
            $job->status = ServiceJob::STATUS_IN_REPAIR;
            $job->save();

            ServiceJobStatusHistory::create([
                'service_job_id' => $job->id,
                'from_status' => $previousStatus,
                'to_status' => ServiceJob::STATUS_IN_REPAIR,
                'actor_id' => $job->customer_id,
                'reason' => "Customer approved estimate v{$estimate->version}. Work authorized.",
                'metadata' => [
                    'version' => $estimate->version,
                    'total_payable_kobo' => $estimate->total_payable_kobo,
                    'decision' => 'approved',
                ],
            ]);

            AuditLog::create([
                'user_id' => $job->customer_id,
                'action' => 'service.estimate.approved',
                'auditable_type' => ServiceEstimate::class,
                'auditable_id' => $estimate->id,
                'new_values' => [
                    'reference' => $job->reference,
                    'version' => $estimate->version,
                ],
                'ip_address' => $metadata['ip'] ?? request()->ip(),
                'user_agent' => $metadata['user_agent'] ?? request()->userAgent(),
            ]);

            return $estimate;
        });
    }

    /**
     * Process customer decline atomically with single-use consumption and trigger fee assessment.
     */
    public function declineEstimate(string $rawToken, ?string $reason = null, array $metadata = []): ServiceEstimate
    {
        $tokenHash = hash('sha256', $rawToken);
        $estimate = ServiceEstimate::where('decision_token_hash', $tokenHash)->firstOrFail();

        if ($estimate->isDecided()) {
            throw ValidationException::withMessages([
                'decision' => ['This estimate has already been decided and cannot be processed again.'],
            ]);
        }

        if ($estimate->isExpired()) {
            throw ValidationException::withMessages([
                'decision' => ['This estimate decision link has expired.'],
            ]);
        }

        return DB::transaction(function () use ($estimate, $reason, $metadata) {
            $affected = ServiceEstimate::where('id', $estimate->id)
                ->where('status', ServiceEstimate::STATUS_SENT)
                ->whereNull('decision_consumed_at')
                ->update([
                    'status' => ServiceEstimate::STATUS_DECLINED,
                    'decision_consumed_at' => now(),
                    'customer_decision_at' => now(),
                    'customer_decline_reason' => $reason,
                    'decision_ip_address' => $metadata['ip'] ?? request()->ip(),
                    'decision_user_agent' => $metadata['user_agent'] ?? request()->userAgent(),
                ]);

            if ($affected === 0) {
                throw ValidationException::withMessages([
                    'decision' => ['Could not process estimate decline: decision already recorded or invalid state.'],
                ]);
            }

            $estimate->refresh();
            $job = $estimate->serviceJob()->lockForUpdate()->firstOrFail();

            if ($estimate->version === 1) {
                // Initial estimate declined: repair stops immediately; assess disclosed fee per DEC-02
                $previousStatus = $job->status;
                $job->status = ServiceJob::STATUS_DECLINED;
                $job->save();

                // Formal fee assessment
                $this->feeAssessmentService->assessDeclinedFee($job);

                ServiceJobStatusHistory::create([
                    'service_job_id' => $job->id,
                    'from_status' => $previousStatus,
                    'to_status' => ServiceJob::STATUS_DECLINED,
                    'actor_id' => $job->customer_id,
                    'reason' => 'Customer declined repair estimate. Repair work stopped.',
                    'metadata' => [
                        'version' => $estimate->version,
                        'decline_reason' => $reason,
                    ],
                ]);
            } else {
                // Supplementary estimate declined: original repair continues with original agreed total
                $job->status = ServiceJob::STATUS_IN_REPAIR;
                $job->save();

                ServiceJobStatusHistory::create([
                    'service_job_id' => $job->id,
                    'from_status' => ServiceJob::STATUS_ESTIMATE_SENT,
                    'to_status' => ServiceJob::STATUS_IN_REPAIR,
                    'actor_id' => $job->customer_id,
                    'reason' => "Customer declined supplementary estimate v{$estimate->version}. Proceeding with original approved work only.",
                    'metadata' => [
                        'version' => $estimate->version,
                        'decline_reason' => $reason,
                    ],
                ]);
            }

            AuditLog::create([
                'user_id' => $job->customer_id,
                'action' => 'service.estimate.declined',
                'auditable_type' => ServiceEstimate::class,
                'auditable_id' => $estimate->id,
                'new_values' => [
                    'reference' => $job->reference,
                    'version' => $estimate->version,
                    'reason' => $reason,
                ],
                'ip_address' => $metadata['ip'] ?? request()->ip(),
                'user_agent' => $metadata['user_agent'] ?? request()->userAgent(),
            ]);

            return $estimate;
        });
    }
}

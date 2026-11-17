<?php

declare(strict_types=1);

namespace App\Services\Services;

use App\Models\AuditLog;
use App\Models\LaunchSetting;
use App\Models\ServiceCollectionCode;
use App\Models\ServiceHandover;
use App\Models\ServiceJob;
use App\Models\ServiceJobStatusHistory;
use App\Models\ServiceReceipt;
use App\Models\ServiceWarranty;
use App\Models\User;
use App\Support\ReferenceGenerator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ServiceHandoverService
{
    public function __construct(
        protected ServiceCollectionCodeService $codeService
    ) {}

    /**
     * Atomically execute device custody release, consume collection code, activate warranty,
     * and transition the service job to permanently completed.
     *
     * Wrapped in bounded transaction retry for deadlock resilience (3 attempts).
     */
    public function executeHandover(int $serviceJobId, array $data, User $staff): ServiceHandover
    {
        // Role authorization check
        if (!$staff->hasRole('owner') && !$staff->hasRole('sales')) {
            throw new AuthorizationException('Only Owner or Sales staff are authorized to execute device handovers.');
        }

        $isOwnerOverride = (bool) ($data['is_owner_override'] ?? false);
        if ($isOwnerOverride && !$staff->hasRole('owner')) {
            throw new AuthorizationException('Only an Owner can authorize a lost-code handover override.');
        }

        return DB::transaction(function () use ($serviceJobId, $data, $staff, $isOwnerOverride) {
            // Level 1 Lock: Parent aggregate root locked first
            $job = ServiceJob::where('id', $serviceJobId)->lockForUpdate()->firstOrFail();

            // 1. Status Check
            if ($job->status !== ServiceJob::STATUS_AWAITING_COLLECTION) {
                throw ValidationException::withMessages([
                    'status' => "Device is not ready for handover. Current status: {$job->status}.",
                ]);
            }

            // 2. Collection Hold Check
            if ($job->has_collection_hold) {
                throw ValidationException::withMessages([
                    'hold' => "Device release is blocked by an active administrative hold: {$job->collection_hold_reason}.",
                ]);
            }

            // 3. Financial Settlement Revalidation
            if (!$job->isFullyPaid()) {
                throw ValidationException::withMessages([
                    'payment' => "Device release prohibited: Repair liability is not fully settled. Current settlement status: {$job->financial_settlement_status}.",
                ]);
            }

            if ($job->outstandingBalanceKobo() > 0) {
                throw ValidationException::withMessages([
                    'payment' => "Device release prohibited: Outstanding balance of ₦" . number_format($job->outstandingBalanceKobo() / 100, 2) . " must be verified paid before collection.",
                ]);
            }

            // 4. Official Unvoided Receipt Check
            $hasIssuedReceipt = $job->receipts()
                ->where('status', ServiceReceipt::STATUS_ISSUED)
                ->exists();

            if (!$hasIssuedReceipt) {
                throw ValidationException::withMessages([
                    'receipt' => 'Device release prohibited: No active, unvoided official receipt (RCP) found for this service job.',
                ]);
            }

            // 5. Code Verification or Owner Override
            $collectionCode = null;
            if ($isOwnerOverride) {
                if (empty($data['override_reason'])) {
                    throw ValidationException::withMessages([
                        'override_reason' => 'A valid justification is mandatory for Owner lost-code overrides.',
                    ]);
                }
            } else {
                $rawCode = (string) ($data['collection_code'] ?? '');
                if (empty($rawCode)) {
                    throw ValidationException::withMessages([
                        'collection_code' => 'The 6-character collection verification code is required.',
                    ]);
                }

                // Level 2 Lock: Child collection code record locked under parent lock
                $collectionCode = ServiceCollectionCode::where('service_job_id', $job->id)
                    ->where('status', ServiceCollectionCode::STATUS_ACTIVE)
                    ->lockForUpdate()
                    ->first();

                if (!$collectionCode) {
                    throw ValidationException::withMessages([
                        'collection_code' => 'No active collection verification code found for this service job.',
                    ]);
                }

                if ($collectionCode->isLocked()) {
                    throw ValidationException::withMessages([
                        'collection_code' => 'Collection code verification is locked due to previous failed attempts.',
                    ]);
                }

                if ($collectionCode->isExpired()) {
                    $collectionCode->update(['status' => ServiceCollectionCode::STATUS_EXPIRED]);
                    throw ValidationException::withMessages([
                        'collection_code' => 'Collection verification code has expired (14-day validity exceeded).',
                    ]);
                }

                if (!$collectionCode->matches($rawCode)) {
                    $attempts = $collectionCode->recordFailedAttempt();
                    $remaining = max(0, ServiceCollectionCode::MAX_ATTEMPTS - $attempts);

                    throw ValidationException::withMessages([
                        'collection_code' => "Invalid collection verification code. {$remaining} attempt(s) remaining.",
                    ]);
                }
            }

            // 6. Collector Identity & Checklist Validation
            $collectorType = $data['collector_type'] ?? ServiceHandover::COLLECTOR_CUSTOMER;
            $collectorName = trim((string) ($data['collector_name'] ?? ''));
            $collectorPhone = trim((string) ($data['collector_phone'] ?? ''));

            if (empty($collectorName) || empty($collectorPhone)) {
                throw ValidationException::withMessages([
                    'collector_name' => 'Collector full name and phone number are mandatory.',
                ]);
            }

            if ($collectorType === ServiceHandover::COLLECTOR_REPRESENTATIVE) {
                if (empty($data['representative_relationship']) || empty($data['id_type_inspected'])) {
                    throw ValidationException::withMessages([
                        'representative_relationship' => 'Relationship and government ID type inspected are mandatory for representative collection.',
                    ]);
                }
            }

            $releasedAt = now();

            // 7. Create Immutable Custody Release Record
            $handover = ServiceHandover::create([
                'service_job_id' => $job->id,
                'service_collection_code_id' => $collectionCode?->id,
                'released_by_id' => $staff->id,
                'collector_type' => $collectorType,
                'collector_name' => $collectorName,
                'collector_phone' => $collectorPhone,
                'representative_relationship' => $data['representative_relationship'] ?? null,
                'id_type_inspected' => $data['id_type_inspected'] ?? null,
                'is_owner_override' => $isOwnerOverride,
                'override_reason' => $data['override_reason'] ?? null,
                'override_by_id' => $isOwnerOverride ? $staff->id : null,
                'condition_verified' => (bool) ($data['condition_verified'] ?? true),
                'condition_notes' => $data['condition_notes'] ?? null,
                'accessories_reconciled' => (bool) ($data['accessories_reconciled'] ?? true),
                'accessories_notes' => $data['accessories_notes'] ?? null,
                'power_on_tested' => (bool) ($data['power_on_tested'] ?? true),
                'customer_acknowledged' => true,
                'acknowledged_at' => $releasedAt,
                'released_at' => $releasedAt,
                'handover_notes' => $data['handover_notes'] ?? null,
            ]);

            // 8. Consume Code
            if ($collectionCode) {
                $collectionCode->consume($staff);
            }

            // 9. Activate Exact 30-Calendar-Day Warranty (DEC-3.5-02 Option B)
            $durationDays = (int) LaunchSetting::where('key', 'service.warranty_duration_days')->value('value') ?: ServiceWarranty::DEFAULT_DURATION_DAYS;
            $warrantyRef = ReferenceGenerator::allocateWarrantyReference((int) $releasedAt->format('Y'));

            $coverageSnapshot = [
                'device_brand' => $job->device_brand,
                'device_model' => $job->device_model,
                'serial_number' => $job->serial_number,
                'reported_fault' => $job->reported_fault,
                'repaired_components' => $job->parts->map(fn ($p) => [
                    'part_name' => $p->part_name,
                    'part_sku' => $p->part_sku,
                    'quantity' => $p->quantity,
                ])->toArray(),
                'approved_estimate' => $job->currentEstimate ? [
                    'reference' => $job->currentEstimate->reference,
                    'amount_kobo' => $job->currentEstimate->total_payable_kobo,
                ] : null,
            ];

            $certificateData = [
                'customer_name' => $job->customer_name,
                'customer_phone' => $job->customer_phone,
                'customer_email' => $job->customer_email,
                'collector_name' => $collectorName,
                'collector_type' => $collectorType,
                'released_at_wat' => $releasedAt->copy()->setTimezone('Africa/Lagos')->format('d M Y, h:i A \W\A\T'),
                'expires_at_wat' => $releasedAt->copy()->addDays($durationDays)->setTimezone('Africa/Lagos')->format('d M Y, h:i A \W\A\T'),
                'terms' => 'Covers repair labor, workmanship and fitted components against recurring defects under normal operating conditions. Excludes physical drops, liquid damage, customer tampering, or unauthorized software/hardware modifications.',
            ];

            $warranty = ServiceWarranty::create([
                'service_job_id' => $job->id,
                'service_handover_id' => $handover->id,
                'warranty_reference' => $warrantyRef,
                'duration_days' => $durationDays,
                'starts_at' => $releasedAt,
                'expires_at' => $releasedAt->copy()->addDays($durationDays),
                'status' => ServiceWarranty::STATUS_ACTIVE,
                'coverage_snapshot' => $coverageSnapshot,
                'certificate_data' => $certificateData,
            ]);

            // 10. Transition Service Job to Terminal Completed Status
            $job->status = ServiceJob::STATUS_COMPLETED;
            $job->save();

            ServiceJobStatusHistory::create([
                'service_job_id' => $job->id,
                'from_status' => ServiceJob::STATUS_AWAITING_COLLECTION,
                'to_status' => ServiceJob::STATUS_COMPLETED,
                'actor_user_id' => $staff->id,
                'staff_name' => $staff->name,
                'customer_note' => 'Device physically released and collected. 30-day post-repair warranty activated.',
                'internal_notes' => "Handover completed by {$staff->name}. Collector: {$collectorName} ({$collectorType}). Warranty: {$warrantyRef}.",
            ]);

            AuditLog::record(
                action: 'service_device_handed_over',
                auditable: $job,
                oldValues: ['status' => ServiceJob::STATUS_AWAITING_COLLECTION],
                newValues: [
                    'status' => ServiceJob::STATUS_COMPLETED,
                    'handover_id' => $handover->id,
                    'warranty_reference' => $warrantyRef,
                    'collector_type' => $collectorType,
                    'is_owner_override' => $isOwnerOverride,
                ],
                userId: $staff->id
            );

            return $handover;
        }, 3);
    }

    /**
     * Toggle administrative collection hold on a service job.
     */
    public function toggleHold(ServiceJob $job, bool $hold, ?string $reason, User $staff): ServiceJob
    {
        if (!$staff->hasRole('owner') && !$staff->hasRole('sales')) {
            throw new AuthorizationException('Only Owner or Sales staff can toggle collection holds.');
        }

        if ($hold && empty($reason)) {
            throw ValidationException::withMessages([
                'reason' => 'A valid reason is mandatory when placing a collection hold.',
            ]);
        }

        $job->update([
            'has_collection_hold' => $hold,
            'collection_hold_reason' => $hold ? $reason : null,
            'collection_hold_placed_at' => $hold ? now() : null,
            'collection_hold_placed_by_id' => $hold ? $staff->id : null,
        ]);

        AuditLog::record(
            action: $hold ? 'service_collection_hold_placed' : 'service_collection_hold_lifted',
            auditable: $job,
            oldValues: ['has_collection_hold' => !$hold],
            newValues: [
                'has_collection_hold' => $hold,
                'reason' => $reason,
            ],
            userId: $staff->id
        );

        return $job;
    }
}

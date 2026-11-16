<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ServiceIntake;
use App\Models\ServiceJob;
use App\Models\ServiceJobStatusHistory;
use App\Models\User;
use App\Support\ReferenceGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ServiceJobService
{
    public function __construct(
        protected ServiceIntakeConsentService $consentService
    ) {}

    /**
     * Create a service booking request with atomic reference allocation.
     * Enforces booking idempotency and records initial status history.
     */
    public function createJob(array $data, ?User $creator = null): ServiceJob
    {
        // 1. Booking idempotency check (prevent duplicate submission within 2 minutes)
        $recentDuplicate = ServiceJob::where('customer_email', $data['customer_email'])
            ->where('customer_phone', $data['customer_phone'])
            ->where('category', $data['category'])
            ->where('device_brand', $data['device_brand'])
            ->where('device_model', $data['device_model'])
            ->where('reported_fault', $data['reported_fault'])
            ->where('created_at', '>=', now()->subMinutes(2))
            ->first();

        if ($recentDuplicate) {
            return $recentDuplicate;
        }

        return DB::transaction(function () use ($data, $creator) {
            // Atomic persistent reference allocation
            $reference = ReferenceGenerator::allocateServiceReference();

            $job = ServiceJob::create([
                'reference' => $reference,
                'customer_id' => $data['customer_id'] ?? ($creator && !$creator->isStaff() ? $creator->id : null),
                'customer_name' => $data['customer_name'],
                'customer_email' => $data['customer_email'],
                'customer_phone' => $data['customer_phone'],
                'category' => $data['category'],
                'device_brand' => $data['device_brand'],
                'device_model' => $data['device_model'],
                'serial_number' => $data['serial_number'] ?? null,
                'service_type' => $data['service_type'],
                'reported_fault' => $data['reported_fault'],
                'accessories_included' => $data['accessories_included'] ?? null,
                'status' => ServiceJob::STATUS_BOOKED,
                'priority' => $data['priority'] ?? ServiceJob::PRIORITY_STANDARD,
            ]);

            ServiceJobStatusHistory::create([
                'service_job_id' => $job->id,
                'from_status' => null,
                'to_status' => ServiceJob::STATUS_BOOKED,
                'changed_by' => $creator?->id,
                'customer_note' => 'Service booking received. Awaiting physical device drop-off at store.',
                'internal_note' => 'Initial online/desk booking registered.',
            ]);

            AuditLog::record(
                'service.job_created',
                $job,
                null,
                [
                    'reference' => $job->reference,
                    'category' => $job->category,
                    'service_type' => $job->service_type,
                ],
                $creator?->id
            );

            return $job;
        }, attempts: 5);
    }

    /**
     * Perform physical counter intake and record immutable consent snapshot.
     */
    public function performIntake(ServiceJob $job, array $data, User $staff): ServiceIntake
    {
        return DB::transaction(function () use ($job, $data, $staff) {
            // Lock job for update
            $job = ServiceJob::where('id', $job->id)->lockForUpdate()->firstOrFail();

            if ($job->status !== ServiceJob::STATUS_BOOKED && $job->status !== ServiceJob::STATUS_RECEIVED) {
                throw new InvalidArgumentException("Cannot perform intake on job with status {$job->status}.");
            }

            // Record legal intake and consent snapshot (fails closed if diagnosis fee unconfigured)
            $intake = $this->consentService->recordIntake($job, $data, $staff);

            $fromStatus = $job->status;
            $job->status = ServiceJob::STATUS_RECEIVED;
            $job->device_passcode_provided = (bool) ($data['device_passcode_provided'] ?? false);
            if (!empty($data['priority'])) {
                $job->priority = $data['priority'];
            }
            if (!empty($data['serial_number'])) {
                $job->serial_number = $data['serial_number'];
            }
            $job->save();

            ServiceJobStatusHistory::create([
                'service_job_id' => $job->id,
                'from_status' => $fromStatus,
                'to_status' => ServiceJob::STATUS_RECEIVED,
                'changed_by' => $staff->id,
                'customer_note' => 'Device physically received at ASATECHUB Kaduna store. Visual inspection completed.',
                'internal_note' => $data['physical_condition_notes'] ?? null,
            ]);

            AuditLog::record(
                'service.intake_completed',
                $job,
                null,
                [
                    'reference' => $job->reference,
                    'disclosed_fee_kobo' => $intake->disclosed_fee_kobo,
                    'consent_method' => $intake->consent_method,
                    'photos_count' => count($intake->intake_photos ?? []),
                ],
                $staff->id
            );

            return $intake;
        });
    }

    /**
     * Assign or reassign technician to a service job.
     */
    public function assignTechnician(ServiceJob $job, User $technician, User $staff): ServiceJob
    {
        if (!$technician->isTechnician() || !$technician->is_active) {
            throw ValidationException::withMessages([
                'assigned_technician_id' => 'The selected user is not an active technician.',
            ]);
        }

        return DB::transaction(function () use ($job, $technician, $staff) {
            $job = ServiceJob::where('id', $job->id)->lockForUpdate()->firstOrFail();

            $prevTechId = $job->assigned_technician_id;
            $job->assigned_technician_id = $technician->id;
            $job->assigned_at = now();

            $fromStatus = $job->status;
            if ($job->status === ServiceJob::STATUS_RECEIVED) {
                $job->status = ServiceJob::STATUS_DIAGNOSING;
            }

            $job->save();

            ServiceJobStatusHistory::create([
                'service_job_id' => $job->id,
                'from_status' => $fromStatus,
                'to_status' => $job->status,
                'changed_by' => $staff->id,
                'customer_note' => $job->status === ServiceJob::STATUS_DIAGNOSING
                    ? 'Technician assigned. Diagnostic evaluation in progress.'
                    : 'Technician assigned to service job.',
                'internal_note' => "Assigned to {$technician->name} (Staff ID: {$technician->id}).",
            ]);

            AuditLog::record(
                'service.technician_assigned',
                $job,
                ['assigned_technician_id' => $prevTechId],
                [
                    'reference' => $job->reference,
                    'assigned_technician_id' => $technician->id,
                ],
                $staff->id
            );

            return $job;
        });
    }

    /**
     * Transition job status with append-only timeline entry.
     */
    public function transitionStatus(
        ServiceJob $job,
        string $toStatus,
        User $actor,
        ?string $customerNote = null,
        ?string $internalNote = null
    ): ServiceJob {
        if (!in_array($toStatus, ServiceJob::STATUSES, true)) {
            throw new InvalidArgumentException("Invalid service status: {$toStatus}");
        }

        return DB::transaction(function () use ($job, $toStatus, $actor, $customerNote, $internalNote) {
            $job = ServiceJob::where('id', $job->id)->lockForUpdate()->firstOrFail();

            $fromStatus = $job->status;
            $job->status = $toStatus;
            $job->save();

            ServiceJobStatusHistory::create([
                'service_job_id' => $job->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'changed_by' => $actor->id,
                'customer_note' => $customerNote ?? "Status updated to " . ucfirst(str_replace('_', ' ', $toStatus)),
                'internal_note' => $internalNote,
            ]);

            AuditLog::record(
                'service.status_transition',
                $job,
                ['status' => $fromStatus],
                [
                    'reference' => $job->reference,
                    'status' => $toStatus,
                ],
                $actor->id
            );

            return $job;
        });
    }
}

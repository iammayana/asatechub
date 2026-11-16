<?php

declare(strict_types=1);

namespace App\Services\Services;

use App\Models\AuditLog;
use App\Models\ServiceJob;
use App\Models\ServiceJobDiagnosis;
use App\Models\ServiceJobStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ServiceDiagnosisService
{
    /**
     * Start the diagnostic bench process for a service job.
     */
    public function startDiagnosis(ServiceJob $job, User $technician): ServiceJobDiagnosis
    {
        $this->authorizeTechnicianAccess($job, $technician);

        if (!in_array($job->status, [ServiceJob::STATUS_RECEIVED, ServiceJob::STATUS_DIAGNOSING], true)) {
            throw ValidationException::withMessages([
                'status' => ["Cannot start diagnosis on job {$job->reference} with status {$job->status}."],
            ]);
        }

        return DB::transaction(function () use ($job, $technician) {
            $previousStatus = $job->status;
            if ($job->status !== ServiceJob::STATUS_DIAGNOSING) {
                $job->status = ServiceJob::STATUS_DIAGNOSING;
                $job->save();

                ServiceJobStatusHistory::create([
                    'service_job_id' => $job->id,
                    'from_status' => $previousStatus,
                    'to_status' => ServiceJob::STATUS_DIAGNOSING,
                    'actor_id' => $technician->id,
                    'reason' => 'Technician commenced diagnostic bench examination.',
                    'metadata' => [
                        'technician_name' => $technician->name,
                        'technician_role' => $technician->role?->name,
                    ],
                ]);

                AuditLog::create([
                    'actor_id' => $technician->id,
                    'action' => 'service.diagnosis.started',
                    'entity_type' => ServiceJob::class,
                    'entity_id' => $job->id,
                    'metadata' => [
                        'reference' => $job->reference,
                        'previous_status' => $previousStatus,
                    ],
                ]);
            }

            return ServiceJobDiagnosis::firstOrCreate(
                ['service_job_id' => $job->id],
                [
                    'technician_id' => $technician->id,
                    'internal_bench_notes' => 'Diagnostic bench testing commenced.',
                    'customer_summary' => 'Technician has commenced initial hardware and software testing.',
                    'diagnostic_status' => ServiceJobDiagnosis::STATUS_IN_PROGRESS,
                ]
            );
        });
    }

    /**
     * Save structured diagnostic findings (private bench notes and customer-facing summary).
     */
    public function saveFindings(ServiceJob $job, array $data, User $technician): ServiceJobDiagnosis
    {
        $this->authorizeTechnicianAccess($job, $technician);

        return DB::transaction(function () use ($job, $data, $technician) {
            $diagnosis = ServiceJobDiagnosis::firstOrNew(['service_job_id' => $job->id]);

            $diagnosis->technician_id = $technician->id;
            $diagnosis->internal_bench_notes = $data['internal_bench_notes'];
            $diagnosis->customer_summary = $data['customer_summary'];

            $newDiagnosticStatus = $data['diagnostic_status'] ?? ServiceJobDiagnosis::STATUS_IN_PROGRESS;
            $diagnosis->diagnostic_status = $newDiagnosticStatus;

            if (in_array($newDiagnosticStatus, [ServiceJobDiagnosis::STATUS_COMPLETED, ServiceJobDiagnosis::STATUS_UNREPAIRABLE], true)) {
                $diagnosis->completed_at = now();
            }

            $diagnosis->save();

            // Also keep high-level customer diagnostic note on parent job in sync
            $job->diagnostic_notes = $data['customer_summary'];
            $job->save();

            AuditLog::create([
                'actor_id' => $technician->id,
                'action' => 'service.diagnosis.findings_saved',
                'entity_type' => ServiceJob::class,
                'entity_id' => $job->id,
                'metadata' => [
                    'reference' => $job->reference,
                    'diagnostic_status' => $newDiagnosticStatus,
                ],
            ]);

            return $diagnosis;
        });
    }

    /**
     * Enforce strict technician assignment isolation (AGENTS.md §4).
     */
    protected function authorizeTechnicianAccess(ServiceJob $job, User $user): void
    {
        if ($user->isOwner() || $user->isSales()) {
            return;
        }

        if ($user->isTechnician() && $job->assigned_technician_id === $user->id) {
            return;
        }

        abort(403, 'Technicians are authorized to access and diagnose assigned service jobs only.');
    }
}

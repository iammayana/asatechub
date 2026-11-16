<?php

declare(strict_types=1);

namespace App\Services\Services;

use App\Models\AuditLog;
use App\Models\ServiceFeeAssessment;
use App\Models\ServiceIntake;
use App\Models\ServiceJob;
use App\Models\ServiceJobStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ServiceFeeAssessmentService
{
    /**
     * Assess the disclosed diagnosis fee when a customer declines a viable repair estimate.
     */
    public function assessDeclinedFee(ServiceJob $job): ServiceFeeAssessment
    {
        return DB::transaction(function () use ($job) {
            $intake = $job->intake;
            $feeAmountKobo = (int) ($intake?->disclosed_fee_kobo ?? 0);

            $status = $feeAmountKobo > 0
                ? ServiceFeeAssessment::STATUS_ASSESSED
                : ServiceFeeAssessment::STATUS_NO_CHARGE;

            $assessment = ServiceFeeAssessment::create([
                'service_job_id' => $job->id,
                'fee_type' => ServiceFeeAssessment::TYPE_DIAGNOSTIC_FEE_DECLINED,
                'amount_kobo' => $feeAmountKobo,
                'status' => $status,
                'exceptional_consent_proven' => false,
                'consent_terms_snapshot' => $intake?->policy_text_snapshot,
            ]);

            $previousStatus = $job->status;
            if ($status === ServiceFeeAssessment::STATUS_ASSESSED) {
                // Device held awaiting diagnosis fee payment or Owner waiver
                $job->status = ServiceJob::STATUS_AWAITING_DIAGNOSIS_FEE_PAYMENT;
                $job->save();

                ServiceJobStatusHistory::create([
                    'service_job_id' => $job->id,
                    'from_status' => $previousStatus,
                    'to_status' => ServiceJob::STATUS_AWAITING_DIAGNOSIS_FEE_PAYMENT,
                    'actor_id' => null,
                    'reason' => "Diagnostic fee obligation of ₦" . number_format($feeAmountKobo / 100, 2) . " assessed following declined estimate.",
                    'metadata' => [
                        'assessment_id' => $assessment->id,
                        'amount_kobo' => $feeAmountKobo,
                    ],
                ]);
            } else {
                $job->status = ServiceJob::STATUS_AWAITING_COLLECTION;
                $job->save();

                ServiceJobStatusHistory::create([
                    'service_job_id' => $job->id,
                    'from_status' => $previousStatus,
                    'to_status' => ServiceJob::STATUS_AWAITING_COLLECTION,
                    'actor_id' => null,
                    'reason' => 'Estimate declined with ₦0 diagnostic fee obligation. Device ready for collection.',
                    'metadata' => [
                        'assessment_id' => $assessment->id,
                    ],
                ]);
            }

            AuditLog::create([
                'user_id' => null,
                'action' => 'service.fee.assessed_on_decline',
                'auditable_type' => ServiceFeeAssessment::class,
                'auditable_id' => $assessment->id,
                'new_values' => [
                    'reference' => $job->reference,
                    'amount_kobo' => $feeAmountKobo,
                    'status' => $status,
                ],
            ]);

            return $assessment;
        });
    }

    public const EXCEPTIONAL_POLICY_VERSION = 'v1.0-exceptional-bench-fee';

    /**
     * Handle an unsuccessful or unrepairable repair attempt under the No-Fix, No-Fee contract.
     * Enforces fail-closed ₦0 default unless immutable affirmative evidence of prior exceptional consent is proven.
     */
    public function assessUnrepairableOutcome(ServiceJob $job): ServiceFeeAssessment
    {
        return DB::transaction(function () use ($job) {
            $intake = $job->intake;
            $policySnapshot = $intake?->policy_text_snapshot ?? '';
            $disclosedFeeKobo = (int) ($intake?->disclosed_fee_kobo ?? 0);

            $isExceptionalConsentProven = $this->verifyAffirmativeExceptionalConsent($intake, $job);

            if ($isExceptionalConsentProven) {
                $feeAmountKobo = $disclosedFeeKobo;
                $status = ServiceFeeAssessment::STATUS_ASSESSED;
                $feeType = ServiceFeeAssessment::TYPE_UNREPAIRABLE_EXCEPTION_FEE;
                $jobStatus = ServiceJob::STATUS_AWAITING_DIAGNOSIS_FEE_PAYMENT;
            } else {
                // Default No-Fix, No-Fee: Zero charges imposed
                $feeAmountKobo = 0;
                $status = ServiceFeeAssessment::STATUS_NO_CHARGE;
                $feeType = ServiceFeeAssessment::TYPE_INSPECTION_FEE;
                $jobStatus = ServiceJob::STATUS_AWAITING_COLLECTION;
            }

            $assessment = ServiceFeeAssessment::create([
                'service_job_id' => $job->id,
                'fee_type' => $feeType,
                'amount_kobo' => $feeAmountKobo,
                'status' => $status,
                'exceptional_consent_proven' => $isExceptionalConsentProven,
                'consent_terms_snapshot' => $policySnapshot,
            ]);

            $previousStatus = $job->status;
            $job->status = $jobStatus;
            $job->save();

            ServiceJobStatusHistory::create([
                'service_job_id' => $job->id,
                'from_status' => $previousStatus,
                'to_status' => $jobStatus,
                'actor_id' => null,
                'reason' => $isExceptionalConsentProven
                    ? "Equipment unrepairable: Exceptional diagnosis fee of ₦" . number_format($feeAmountKobo / 100, 2) . " assessed per proven intake consent."
                    : "Equipment unrepairable: No-Fix, No-Fee contract enforced. ₦0 payable.",
                'metadata' => [
                    'assessment_id' => $assessment->id,
                    'exceptional_consent_proven' => $isExceptionalConsentProven,
                ],
            ]);

            AuditLog::create([
                'user_id' => null,
                'action' => 'service.fee.unrepairable_assessment',
                'auditable_type' => ServiceFeeAssessment::class,
                'auditable_id' => $assessment->id,
                'new_values' => [
                    'reference' => $job->reference,
                    'amount_kobo' => $feeAmountKobo,
                    'status' => $status,
                    'exceptional_consent_proven' => $isExceptionalConsentProven,
                ],
            ]);

            return $assessment;
        });
    }

    /**
     * Rigorously verify prior, specific, immutable affirmative customer acceptance
     * of a non-refundable unrepairable diagnostic bench fee.
     * Rejects keyword regex matching; fails closed to false on any ambiguity, prohibition, or retrospective backfill.
     */
    public function verifyAffirmativeExceptionalConsent(?ServiceIntake $intake, ?ServiceJob $job = null): bool
    {
        if ($intake === null) {
            return false;
        }

        // 1. Must have valid acknowledged timestamp and positive disclosed fee
        if ($intake->acknowledged_at === null || (int) $intake->disclosed_fee_kobo <= 0) {
            return false;
        }

        // 2. Acceptance must occur BEFORE the diagnosis outcome (no retrospective backfilling)
        $diagnosis = $job?->diagnosis ?? $intake->serviceJob?->diagnosis;
        if ($diagnosis?->completed_at !== null && $intake->acknowledged_at->gt($diagnosis->completed_at)) {
            return false;
        }

        // 3. Generic consent method alone is NEVER sufficient
        if (empty($intake->consent_method)) {
            return false;
        }

        // 4. Must be bound to a designated exceptional bench fee policy version
        // Standard intake policies (v1.0, v1.0-2026-11) enforce No-Fix No-Fee and can never authorize an unrepairable charge
        $policyVersion = strtolower(trim((string) $intake->policy_version));
        if (!str_contains($policyVersion, 'exceptional-bench-fee') && !str_contains($policyVersion, 'exceptional-fee')) {
            return false;
        }

        $policySnapshot = (string) $intake->policy_text_snapshot;
        if (trim($policySnapshot) === '') {
            return false;
        }
        $policyLower = strtolower($policySnapshot);

        // 5. Reject any policy text containing prohibitive, negative, or standard No-Fix No-Fee terms
        $prohibitivePhrases = [
            'no fee',
            'no charge',
            'zero fee',
            'zero charge',
            'without fee',
            'without charge',
            'fee waived',
            'waives the fee',
            'not liable',
            'no-fix no-fee',
            'no fix no fee',
            'will not be charged',
            'shall not be charged',
            'free of charge',
        ];

        foreach ($prohibitivePhrases as $prohibitive) {
            if (str_contains($policyLower, $prohibitive)) {
                return false;
            }
        }

        // 6. Must contain express affirmative covenant of customer obligation to pay regardless of repairability
        $hasAffirmativeCovenant = (str_contains($policyLower, 'affirmatively agrees') && str_contains($policyLower, 'to pay'))
            || (str_contains($policyLower, 'covenants') && str_contains($policyLower, 'to pay'))
            || (str_contains($policyLower, 'non-refundable') && (str_contains($policyLower, 'whether or not') || str_contains($policyLower, 'regardless')));

        if (!$hasAffirmativeCovenant) {
            return false;
        }

        // 7. Must have documented affirmative customer acceptance record in staff attestation notes
        $staffAttestation = strtolower(trim((string) $intake->staff_attestation_note));
        if (empty($staffAttestation)) {
            return false;
        }

        $hasAffirmativeAttestation = str_contains($staffAttestation, 'exceptional bench fee')
            || str_contains($staffAttestation, 'customer accepted unrepairable fee')
            || str_contains($staffAttestation, 'signed exceptional fee addendum')
            || str_contains($staffAttestation, 'accepted non-refundable bench fee');

        if (!$hasAffirmativeAttestation) {
            return false;
        }

        return true;
    }

    /**
     * Authorize an Owner fee waiver for a diagnostic fee assessment.
     * Strictly restricted to the Owner role (Sales & Technicians denied).
     */
    public function waiveFee(ServiceFeeAssessment $assessment, string $reason, User $owner): ServiceFeeAssessment
    {
        if (!$owner->isOwner()) {
            abort(403, 'Only the Owner is authorized to grant diagnosis fee waivers.');
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'waiver_reason' => ['A valid justification is required to waive a diagnosis fee obligation.'],
            ]);
        }

        if ($assessment->status !== ServiceFeeAssessment::STATUS_ASSESSED) {
            throw ValidationException::withMessages([
                'status' => ["Cannot waive fee assessment with status '{$assessment->status}'."],
            ]);
        }

        return DB::transaction(function () use ($assessment, $reason, $owner) {
            $assessment->update([
                'status' => ServiceFeeAssessment::STATUS_WAIVED,
                'waived_by_id' => $owner->id,
                'waived_at' => now(),
                'waiver_reason' => $reason,
            ]);

            $job = $assessment->serviceJob()->lockForUpdate()->firstOrFail();
            $previousStatus = $job->status;

            // Fee is waived -> device becomes eligible for collection (Stage 3.5 will handle actual handover code)
            $job->status = ServiceJob::STATUS_AWAITING_COLLECTION;
            $job->save();

            ServiceJobStatusHistory::create([
                'service_job_id' => $job->id,
                'from_status' => $previousStatus,
                'to_status' => ServiceJob::STATUS_AWAITING_COLLECTION,
                'actor_id' => $owner->id,
                'reason' => "Diagnostic fee waived by Owner {$owner->name}. Reason: {$reason}",
                'metadata' => [
                    'assessment_id' => $assessment->id,
                    'waived_by' => $owner->id,
                    'reason' => $reason,
                ],
            ]);

            AuditLog::create([
                'user_id' => $owner->id,
                'action' => 'service.fee.waived',
                'auditable_type' => ServiceFeeAssessment::class,
                'auditable_id' => $assessment->id,
                'new_values' => [
                    'reference' => $job->reference,
                    'reason' => $reason,
                ],
            ]);

            return $assessment;
        });
    }
}

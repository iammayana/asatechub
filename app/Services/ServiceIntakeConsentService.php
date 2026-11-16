<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\LaunchSetting;
use App\Models\ServiceIntake;
use App\Models\ServiceJob;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class ServiceIntakeConsentService
{
    public const CURRENT_POLICY_VERSION = 'v1.0-2026-11';

    /**
     * Resolve the configured diagnosis fee in kobo.
     * Enforces fail-closed: fails if setting is missing, null, or <= 0.
     *
     * @throws ValidationException
     */
    public function resolveConfiguredDiagnosisFeeKobo(): int
    {
        $settingValue = LaunchSetting::get('service_diagnosis_fee_kobo')
            ?? LaunchSetting::get('service.diagnosis_fee_kobo');

        if ($settingValue === null || $settingValue === '' || !is_numeric($settingValue)) {
            throw ValidationException::withMessages([
                'diagnosis_fee' => 'Chargeable intake blocked: Business Owner has not configured the technical diagnosis fee in Launch Setup (service_diagnosis_fee_kobo).',
            ]);
        }

        $feeKobo = (int) $settingValue;

        if ($feeKobo <= 0) {
            throw ValidationException::withMessages([
                'diagnosis_fee' => 'Chargeable intake blocked: Technical diagnosis fee must be greater than zero.',
            ]);
        }

        return $feeKobo;
    }

    /**
     * Generate the statutory legal policy snapshot text for DEC-02.
     */
    public function generatePolicySnapshot(int $feeKobo): string
    {
        $feeNaira = number_format($feeKobo / 100, 2);

        return "ASATECHUB Computer Products & ICT Services Diagnostic Agreement (DEC-02 Fee Credited Policy): "
            . "A technical diagnostic inspection fee of ₦{$feeNaira} is disclosed and acknowledged at physical intake. "
            . "If you proceed with the authorized repair estimate, the full diagnosis fee is credited directly toward the final repair cost. "
            . "If repair is declined or deemed unfeasible (No-Fix No-Fee policy), diagnosis fee terms apply as acknowledged. "
            . "All bench testing is performed non-intrusively via external diagnostic media without retaining customer device passcodes.";
    }

    /**
     * Create an immutable service intake and consent snapshot.
     */
    public function recordIntake(ServiceJob $job, array $data, ?User $staff = null): ServiceIntake
    {
        $feeKobo = $this->resolveConfiguredDiagnosisFeeKobo();
        $policySnapshot = $this->generatePolicySnapshot($feeKobo);

        return ServiceIntake::create([
            'service_job_id' => $job->id,
            'intake_staff_id' => $staff?->id,
            'physical_condition_notes' => $data['physical_condition_notes'] ?? null,
            'accessories_verified' => $data['accessories_verified'] ?? null,
            'intake_photos' => $data['intake_photos'] ?? [],
            'disclosed_fee_kobo' => $feeKobo,
            'policy_version' => self::CURRENT_POLICY_VERSION,
            'policy_text_snapshot' => $policySnapshot,
            'acknowledged_at' => now(),
            'consent_method' => $data['consent_method'],
            'staff_attestation_note' => $data['staff_attestation_note'] ?? null,
        ]);
    }
}

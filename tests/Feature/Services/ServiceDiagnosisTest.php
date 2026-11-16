<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Role;
use App\Models\ServiceFeeAssessment;
use App\Models\ServiceIntake;
use App\Models\ServiceJob;
use App\Models\ServiceJobDiagnosis;
use App\Models\User;
use App\Services\Services\ServiceFeeAssessmentService;
use App\Support\ReferenceGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ServiceDiagnosisTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $technician1;
    protected User $technician2;
    protected User $customer;
    protected ServiceJob $job;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician']);

        $this->owner = User::factory()->create(['role_id' => $ownerRole->id]);
        $this->technician1 = User::factory()->create(['role_id' => $techRole->id, 'name' => 'Assigned Tech']);
        $this->technician2 = User::factory()->create(['role_id' => $techRole->id, 'name' => 'Other Tech']);
        $this->customer = User::factory()->create();

        $this->job = ServiceJob::create([
            'reference' => ReferenceGenerator::allocateServiceReference(2026),
            'customer_id' => $this->customer->id,
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '08012345678',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'HP',
            'device_model' => 'EliteBook 840 G6',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'No power, battery light blinks orange.',
            'status' => ServiceJob::STATUS_RECEIVED,
            'priority' => ServiceJob::PRIORITY_STANDARD,
            'assigned_technician_id' => $this->technician1->id,
            'assigned_at' => now(),
        ]);

        ServiceIntake::create([
            'service_job_id' => $this->job->id,
            'intake_staff_id' => $this->owner->id,
            'physical_condition_notes' => 'Minor scratch on lid.',
            'accessories_verified' => 'Original charger.',
            'disclosed_fee_kobo' => 500000, // ₦5,000
            'policy_version' => 'v1.0-2026-11',
            'policy_text_snapshot' => 'ASATECHUB Diagnostic Agreement (DEC-02): If repair is declined or deemed unfeasible (No-Fix No-Fee policy), diagnosis fee terms apply as acknowledged.',
            'acknowledged_at' => now(),
            'consent_method' => 'in_person_digital_counter_tick',
            'staff_attestation_note' => 'Standard intake counter confirmation.',
        ]);
    }

    public function test_assigned_technician_can_start_diagnosis_and_status_moves_to_diagnosing(): void
    {
        $response = $this->actingAs($this->technician1)
            ->post("/admin/technician/jobs/{$this->job->reference}/diagnose/start");

        $response->assertRedirect();
        $this->job->refresh();

        $this->assertSame(ServiceJob::STATUS_DIAGNOSING, $this->job->status);
        $this->assertDatabaseHas('service_job_diagnoses', [
            'service_job_id' => $this->job->id,
            'technician_id' => $this->technician1->id,
            'diagnostic_status' => ServiceJobDiagnosis::STATUS_IN_PROGRESS,
        ]);
    }

    public function test_unassigned_technician_cannot_start_diagnosis_or_save_findings_returns_403(): void
    {
        $resStart = $this->actingAs($this->technician2)
            ->post("/admin/technician/jobs/{$this->job->reference}/diagnose/start");
        $resStart->assertStatus(403);

        $resSave = $this->actingAs($this->technician2)
            ->post("/admin/technician/jobs/{$this->job->reference}/findings", [
                'internal_bench_notes' => 'Unauthorized notes',
                'customer_summary' => 'Unauthorized summary',
                'diagnostic_status' => 'completed',
            ]);
        $resSave->assertStatus(403);
    }

    public function test_technician_can_save_internal_bench_notes_and_customer_summary(): void
    {
        $response = $this->actingAs($this->technician1)
            ->post("/admin/technician/jobs/{$this->job->reference}/findings", [
                'internal_bench_notes' => 'Short circuit on 19V rail. Mosfet Q502 blown. Replaced charging IC.',
                'customer_summary' => 'Motherboard charging circuitry defect identified. Requires component replacement.',
                'diagnostic_status' => ServiceJobDiagnosis::STATUS_COMPLETED,
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('service_job_diagnoses', [
            'service_job_id' => $this->job->id,
            'diagnostic_status' => ServiceJobDiagnosis::STATUS_COMPLETED,
            'internal_bench_notes' => 'Short circuit on 19V rail. Mosfet Q502 blown. Replaced charging IC.',
            'customer_summary' => 'Motherboard charging circuitry defect identified. Requires component replacement.',
        ]);
    }

    public function test_internal_bench_notes_are_never_exposed_in_customer_tracking_view(): void
    {
        ServiceJobDiagnosis::create([
            'service_job_id' => $this->job->id,
            'technician_id' => $this->technician1->id,
            'internal_bench_notes' => 'HIGHLY_CONFIDENTIAL_BENCH_VOLTAGE_LOGS_MOSFET_P24',
            'customer_summary' => 'PUBLIC_SAFE_SUMMARY_POWER_CIRCUIT_FAULT',
            'diagnostic_status' => ServiceJobDiagnosis::STATUS_COMPLETED,
        ]);

        $response = $this->actingAs($this->customer)
            ->get("/services/{$this->job->reference}");

        $response->assertOk();
        $response->assertDontSee('HIGHLY_CONFIDENTIAL_BENCH_VOLTAGE_LOGS_MOSFET_P24');
    }

    public function test_unrepairable_diagnostic_outcome_enforces_default_no_fix_no_fee_with_zero_charges(): void
    {
        // Standard intake with default DEC-02 No-Fix No-Fee policy version
        $feeService = app(ServiceFeeAssessmentService::class);
        $assessment = $feeService->assessUnrepairableOutcome($this->job);

        $this->assertSame(ServiceFeeAssessment::STATUS_NO_CHARGE, $assessment->status);
        $this->assertSame(0, $assessment->amount_kobo);
        $this->assertFalse($assessment->exceptional_consent_proven);

        $this->job->refresh();
        $this->assertSame(ServiceJob::STATUS_AWAITING_COLLECTION, $this->job->status);
    }

    public function test_negative_generic_consent_method_alone_cannot_authorize_unrepairable_diagnostic_charge(): void
    {
        // Even with a generic verbal/digital consent method, without structured affirmative proof, it FAILS CLOSED
        $this->job->intake->update([
            'consent_method' => 'in_person_digital_counter_tick',
            'policy_version' => 'v1.0-2026-11',
            'policy_text_snapshot' => 'General inspection terms. Standard diagnosis fee applies only if repair quotation is declined by customer.',
            'staff_attestation_note' => 'Standard counter tick.',
        ]);

        $feeService = app(ServiceFeeAssessmentService::class);
        $assessment = $feeService->assessUnrepairableOutcome($this->job);

        // Must fail closed to ₦0
        $this->assertSame(0, $assessment->amount_kobo);
        $this->assertSame(ServiceFeeAssessment::STATUS_NO_CHARGE, $assessment->status);
        $this->assertFalse($assessment->exceptional_consent_proven);
    }

    public function test_negative_policy_wording_expressly_prohibiting_fee_fails_closed_to_zero_naira(): void
    {
        // Policy text containing words relating to fees and unsuccessful repairs, but explicitly prohibiting the fee:
        // "No fee will be charged if the repair is unsuccessful."
        $this->job->intake->update([
            'policy_version' => 'v1.0-exceptional-bench-fee', // Even if version claims exception
            'policy_text_snapshot' => 'No fee will be charged if the repair is unsuccessful. Catastrophic board damage is evaluated free of charge.',
            'staff_attestation_note' => 'Customer confirmed no fee understanding.',
            'disclosed_fee_kobo' => 500000,
            'acknowledged_at' => now(),
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        $feeService = app(ServiceFeeAssessmentService::class);
        $assessment = $feeService->assessUnrepairableOutcome($this->job);

        // Must fail closed to ₦0
        $this->assertSame(0, $assessment->amount_kobo);
        $this->assertSame(ServiceFeeAssessment::STATUS_NO_CHARGE, $assessment->status);
        $this->assertFalse($assessment->exceptional_consent_proven);
        $this->job->refresh();
        $this->assertSame(ServiceJob::STATUS_AWAITING_COLLECTION, $this->job->status);
    }

    public function test_negative_policy_wording_merely_explaining_possible_fees_fails_closed_to_zero_naira(): void
    {
        // Policy text merely discussing or explaining potential bench costs without affirmative customer covenant:
        $this->job->intake->update([
            'policy_version' => 'v1.0-exceptional-bench-fee',
            'policy_text_snapshot' => 'In severe cases, complex electronics may incur diagnostic costs depending on lab equipment usage.',
            'staff_attestation_note' => 'General explanation given to customer.',
            'disclosed_fee_kobo' => 500000,
            'acknowledged_at' => now(),
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        $feeService = app(ServiceFeeAssessmentService::class);
        $assessment = $feeService->assessUnrepairableOutcome($this->job);

        // Must fail closed to ₦0
        $this->assertSame(0, $assessment->amount_kobo);
        $this->assertSame(ServiceFeeAssessment::STATUS_NO_CHARGE, $assessment->status);
        $this->assertFalse($assessment->exceptional_consent_proven);
    }

    public function test_negative_lacking_affirmative_acceptance_attestation_fails_closed(): void
    {
        // Terms contain affirmative covenant, but staff attestation note is empty or lacks specific acceptance of the exception:
        $this->job->intake->update([
            'policy_version' => 'v1.0-exceptional-bench-fee',
            'policy_text_snapshot' => 'Customer affirmatively agrees and covenants to pay the non-refundable diagnostic bench fee of ₦5,000.00 whether or not equipment is repairable.',
            'staff_attestation_note' => null, // Missing affirmative acceptance attestation
            'disclosed_fee_kobo' => 500000,
            'acknowledged_at' => now(),
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        $feeService = app(ServiceFeeAssessmentService::class);
        $assessment = $feeService->assessUnrepairableOutcome($this->job);

        // Must fail closed to ₦0
        $this->assertSame(0, $assessment->amount_kobo);
        $this->assertSame(ServiceFeeAssessment::STATUS_NO_CHARGE, $assessment->status);
        $this->assertFalse($assessment->exceptional_consent_proven);
    }

    public function test_exceptional_diagnosis_charge_assessed_only_when_full_structured_immutable_affirmative_proof_exists(): void
    {
        // When all 6 structured criteria for affirmative exceptional consent are met:
        // 1. Designated exceptional policy version
        // 2. Disclosed fee > 0
        // 3. Acknowledged timestamp recorded
        // 4. Zero prohibitory or negative phrases
        // 5. Express affirmative payment covenant in terms
        // 6. Explicit customer acceptance recorded in staff attestation note
        $this->job->intake->update([
            'policy_version' => 'v1.0-exceptional-bench-fee',
            'policy_text_snapshot' => 'Customer affirmatively agrees and covenants to pay the non-refundable diagnostic bench fee of ₦5,000.00 whether or not equipment is repairable.',
            'staff_attestation_note' => 'Customer signed exceptional bench fee addendum in person at counter.',
            'disclosed_fee_kobo' => 500000,
            'acknowledged_at' => now(),
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        $feeService = app(ServiceFeeAssessmentService::class);
        $assessment = $feeService->assessUnrepairableOutcome($this->job);

        $this->assertSame(ServiceFeeAssessment::STATUS_ASSESSED, $assessment->status);
        $this->assertSame(500000, $assessment->amount_kobo);
        $this->assertTrue($assessment->exceptional_consent_proven);

        $this->job->refresh();
        $this->assertSame(ServiceJob::STATUS_AWAITING_DIAGNOSIS_FEE_PAYMENT, $this->job->status);
    }

    public function test_negative_retrospective_backfilled_consent_after_diagnosis_completion_fails_closed_to_zero_naira(): void
    {
        // Diagnosis completed 3 hours ago with unrepairable outcome
        $diagnosis = ServiceJobDiagnosis::create([
            'service_job_id' => $this->job->id,
            'technician_id' => $this->technician1->id,
            'internal_bench_notes' => 'Catastrophic interlayer PCB fracture.',
            'customer_summary' => 'Unrepairable motherboard fault.',
            'diagnostic_status' => ServiceJobDiagnosis::STATUS_UNREPAIRABLE,
            'completed_at' => now()->subHours(3),
        ]);

        // Retrospective backfill attempt: intake acknowledged_at recorded AFTER diagnosis completed (e.g. now)
        $this->job->intake->update([
            'policy_version' => 'v1.0-exceptional-bench-fee',
            'policy_text_snapshot' => 'Customer affirmatively agrees and covenants to pay the non-refundable diagnostic bench fee of ₦5,000.00 whether or not equipment is repairable.',
            'staff_attestation_note' => 'Customer signed exceptional bench fee addendum in person at counter.',
            'disclosed_fee_kobo' => 500000,
            'acknowledged_at' => now(), // Post-diagnosis timestamp -> invalid backfill
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        $feeService = app(ServiceFeeAssessmentService::class);
        $assessment = $feeService->assessUnrepairableOutcome($this->job);

        // Must fail closed to ₦0 due to retrospective backfill guard
        $this->assertSame(0, $assessment->amount_kobo);
        $this->assertSame(ServiceFeeAssessment::STATUS_NO_CHARGE, $assessment->status);
        $this->assertFalse($assessment->exceptional_consent_proven);
        $this->job->refresh();
        $this->assertSame(ServiceJob::STATUS_AWAITING_COLLECTION, $this->job->status);
    }
}

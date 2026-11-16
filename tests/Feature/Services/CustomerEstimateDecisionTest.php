<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\ServiceEstimate;
use App\Models\ServiceEstimateItem;
use App\Models\ServiceFeeAssessment;
use App\Models\ServiceIntake;
use App\Models\ServiceJob;
use App\Models\ServiceJobStatusHistory;
use App\Models\User;
use App\Services\Services\ServiceEstimateService;
use App\Support\ReferenceGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomerEstimateDecisionTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected ServiceJob $job;
    protected ServiceEstimateService $estimateService;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician']);

        $this->owner = User::factory()->create(['role_id' => $ownerRole->id]);
        $this->sales = User::factory()->create(['role_id' => $salesRole->id]);
        $this->technician = User::factory()->create(['role_id' => $techRole->id]);
        $this->customer = User::factory()->create();

        $this->job = ServiceJob::create([
            'reference' => ReferenceGenerator::allocateServiceReference(2026),
            'customer_id' => $this->customer->id,
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '08012345678',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'HP',
            'device_model' => 'Spectre x360',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Battery swollen and keyboard non-responsive.',
            'status' => ServiceJob::STATUS_DIAGNOSING,
            'priority' => ServiceJob::PRIORITY_STANDARD,
            'assigned_technician_id' => $this->technician->id,
            'assigned_at' => now(),
        ]);

        ServiceIntake::create([
            'service_job_id' => $this->job->id,
            'intake_staff_id' => $this->owner->id,
            'physical_condition_notes' => 'Keyboard bulging.',
            'accessories_verified' => 'Power adapter.',
            'disclosed_fee_kobo' => 500000, // ₦5,000
            'policy_version' => 'v1.0',
            'policy_text_snapshot' => 'Diagnosis fee of ₦5,000 is absorbed if repair proceeds under DEC-02.',
            'acknowledged_at' => now(),
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        $this->estimateService = app(ServiceEstimateService::class);
    }

    protected function createAndSendEstimate(): array
    {
        $payload = [
            'valid_until' => now()->addDays(7)->toDateString(),
            'notes_to_customer' => 'Battery replacement and keyboard servicing.',
            'items' => [
                [
                    'item_type' => 'part',
                    'description' => 'HP OEM Battery',
                    'quantity' => 1,
                    'unit_price_kobo' => 3000000, // ₦30,000
                ],
                [
                    'item_type' => 'labour',
                    'description' => 'Internal cleaning and installation labour',
                    'quantity' => 1,
                    'unit_price_kobo' => 1000000, // ₦10,000
                    'is_absorbed_diagnosis' => true,
                ],
            ],
        ];

        $draft = $this->estimateService->createDraftEstimate($this->job, $payload, $this->technician);
        $result = $this->estimateService->sendEstimate($draft, $this->sales);

        return [$result['estimate'], $result['raw_token']];
    }

    public function test_customer_can_view_estimate_via_valid_raw_token(): void
    {
        [$estimate, $rawToken] = $this->createAndSendEstimate();

        $response = $this->get(route('services.estimate.show', ['token' => $rawToken]));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/CustomerEstimateReview')
            ->where('rawToken', $rawToken)
            ->where('estimate.version', 1)
            ->where('estimate.total_payable_kobo', 4000000)
            ->where('isDecided', false)
            ->where('isExpired', false)
            ->has('items', 2)
        );
    }

    public function test_customer_cannot_view_estimate_with_tampered_or_invalid_token(): void
    {
        $response = $this->get(route('services.estimate.show', ['token' => 'invalid-tampered-token-12345']));

        $response->assertStatus(404);
    }

    public function test_customer_approving_estimate_transitions_status_to_in_repair_and_consumes_token(): void
    {
        [$estimate, $rawToken] = $this->createAndSendEstimate();

        $response = $this->post(route('services.estimate.decide', ['token' => $rawToken]), [
            'decision' => 'approve',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        $estimate->refresh();
        $this->assertEquals(ServiceEstimate::STATUS_APPROVED, $estimate->status);
        $this->assertNotNull($estimate->decision_consumed_at);
        $this->assertNotNull($estimate->customer_decision_at);

        $this->job->refresh();
        $this->assertEquals(ServiceJob::STATUS_IN_REPAIR, $this->job->status);

        // Verify audit log exists
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'service.estimate.approved',
            'auditable_type' => ServiceEstimate::class,
            'auditable_id' => $estimate->id,
        ]);
    }

    public function test_concurrent_competing_approvals_only_one_commits_and_no_duplicate_records(): void
    {
        [$estimate, $rawToken] = $this->createAndSendEstimate();

        // 1. Initial state: Exactly 0 status history for in_repair and 0 decision audit logs (only draft_created and sent exist)
        $this->assertEquals(0, ServiceJobStatusHistory::where('service_job_id', $this->job->id)->where('to_status', ServiceJob::STATUS_IN_REPAIR)->count());
        $this->assertEquals(0, AuditLog::where('auditable_type', ServiceEstimate::class)->where('auditable_id', $estimate->id)->where('action', 'service.estimate.approved')->count());
        $this->assertEquals(2, AuditLog::where('auditable_type', ServiceEstimate::class)->where('auditable_id', $estimate->id)->count());

        // 2. First decision: Approve succeeds
        $firstResponse = $this->post(route('services.estimate.decide', ['token' => $rawToken]), [
            'decision' => 'approve',
        ]);
        $firstResponse->assertStatus(302);
        $firstResponse->assertSessionHas('success');

        // 3. Competing concurrent approval attempt with the exact same rawToken fails validation
        $secondResponse = $this->post(route('services.estimate.decide', ['token' => $rawToken]), [
            'decision' => 'approve',
        ]);
        $secondResponse->assertStatus(302);
        $secondResponse->assertSessionHasErrors(['decision']);

        // 4. Competing service call directly throws ValidationException
        try {
            $this->estimateService->approveEstimate($rawToken);
            $this->fail('Expected ValidationException was not thrown on concurrent estimate approval.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('decision', $e->errors());
        }

        // 5. Invariant verification: Exactly 1 transition to in_repair, exactly 1 decision audit log entry, NO duplicates
        $estimate->refresh();
        $this->assertEquals(ServiceEstimate::STATUS_APPROVED, $estimate->status);
        $this->assertEquals(1, ServiceJobStatusHistory::where('service_job_id', $this->job->id)->where('to_status', ServiceJob::STATUS_IN_REPAIR)->count());
        $this->assertEquals(1, AuditLog::where('auditable_type', ServiceEstimate::class)->where('auditable_id', $estimate->id)->where('action', 'service.estimate.approved')->count());
        $this->assertEquals(3, AuditLog::where('auditable_type', ServiceEstimate::class)->where('auditable_id', $estimate->id)->count());
    }

    public function test_concurrent_competing_approval_and_decline_only_one_commits_and_no_duplicate_records(): void
    {
        [$estimate, $rawToken] = $this->createAndSendEstimate();

        // 1. First decision: Approve succeeds
        $firstResponse = $this->post(route('services.estimate.decide', ['token' => $rawToken]), [
            'decision' => 'approve',
        ]);
        $firstResponse->assertStatus(302);
        $firstResponse->assertSessionHas('success');

        // 2. Competing decline attempt for the same token fails validation
        $competingResponse = $this->post(route('services.estimate.decide', ['token' => $rawToken]), [
            'decision' => 'decline',
            'decline_reason' => 'Customer changed mind and chose decline.',
        ]);
        $competingResponse->assertStatus(302);
        $competingResponse->assertSessionHasErrors(['decision']);

        // 3. Competing service decline attempt directly throws ValidationException
        try {
            $this->estimateService->declineEstimate($rawToken, 'Late competing decline');
            $this->fail('Expected ValidationException was not thrown on competing decline.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('decision', $e->errors());
        }

        // 4. Verify state and assert NO diagnosis fee assessment was created because approval committed first
        $estimate->refresh();
        $this->assertEquals(ServiceEstimate::STATUS_APPROVED, $estimate->status);
        $this->job->refresh();
        $this->assertEquals(ServiceJob::STATUS_IN_REPAIR, $this->job->status);

        $this->assertEquals(0, ServiceFeeAssessment::where('service_job_id', $this->job->id)->count());
        $this->assertEquals(1, ServiceJobStatusHistory::where('service_job_id', $this->job->id)->where('to_status', ServiceJob::STATUS_IN_REPAIR)->count());
        $this->assertEquals(0, ServiceJobStatusHistory::where('service_job_id', $this->job->id)->where('to_status', ServiceJob::STATUS_AWAITING_DIAGNOSIS_FEE_PAYMENT)->count());
        $this->assertEquals(1, AuditLog::where('auditable_type', ServiceEstimate::class)->where('auditable_id', $estimate->id)->where('action', 'service.estimate.approved')->count());
        $this->assertEquals(0, AuditLog::where('auditable_type', ServiceEstimate::class)->where('auditable_id', $estimate->id)->where('action', 'service.estimate.declined')->count());
        $this->assertEquals(3, AuditLog::where('auditable_type', ServiceEstimate::class)->where('auditable_id', $estimate->id)->count());
    }

    public function test_concurrent_competing_decline_wins_before_approval(): void
    {
        [$estimate, $rawToken] = $this->createAndSendEstimate();

        // 1. First decision: Decline succeeds
        $declineResponse = $this->post(route('services.estimate.decide', ['token' => $rawToken]), [
            'decision' => 'decline',
            'decline_reason' => 'Device replacement preferred.',
        ]);
        $declineResponse->assertStatus(302);
        $declineResponse->assertSessionHas('notice');

        // 2. Competing approval attempt for the same token fails validation
        $competingResponse = $this->post(route('services.estimate.decide', ['token' => $rawToken]), [
            'decision' => 'approve',
        ]);
        $competingResponse->assertStatus(302);
        $competingResponse->assertSessionHasErrors(['decision']);

        // 3. Competing service approval attempt directly throws ValidationException
        try {
            $this->estimateService->approveEstimate($rawToken);
            $this->fail('Expected ValidationException was not thrown on competing approval.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('decision', $e->errors());
        }

        // 4. Verify state: Status is awaiting_diagnosis_fee_payment, fee assessment is created exactly once
        $estimate->refresh();
        $this->assertEquals(ServiceEstimate::STATUS_DECLINED, $estimate->status);
        $this->job->refresh();
        $this->assertEquals(ServiceJob::STATUS_AWAITING_DIAGNOSIS_FEE_PAYMENT, $this->job->status);

        $this->assertEquals(1, ServiceFeeAssessment::where('service_job_id', $this->job->id)->count());
        $this->assertEquals(0, ServiceJobStatusHistory::where('service_job_id', $this->job->id)->where('to_status', ServiceJob::STATUS_IN_REPAIR)->count());
        $this->assertEquals(1, ServiceJobStatusHistory::where('service_job_id', $this->job->id)->where('to_status', ServiceJob::STATUS_AWAITING_DIAGNOSIS_FEE_PAYMENT)->count());
        $this->assertEquals(1, AuditLog::where('auditable_type', ServiceEstimate::class)->where('auditable_id', $estimate->id)->where('action', 'service.estimate.declined')->count());
        $this->assertEquals(0, AuditLog::where('auditable_type', ServiceEstimate::class)->where('auditable_id', $estimate->id)->where('action', 'service.estimate.approved')->count());
        $this->assertEquals(3, AuditLog::where('auditable_type', ServiceEstimate::class)->where('auditable_id', $estimate->id)->count());
    }

    public function test_expired_estimate_decision_fails_validation(): void
    {
        [$estimate, $rawToken] = $this->createAndSendEstimate();

        // Expire the estimate decision token
        $estimate->update([
            'decision_token_expires_at' => now()->subDay(),
            'valid_until' => now()->subDay()->toDateString(),
        ]);

        $response = $this->post(route('services.estimate.decide', ['token' => $rawToken]), [
            'decision' => 'approve',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHasErrors(['decision']);
    }

    public function test_customer_declining_estimate_transitions_to_declined_and_triggers_fee_assessment(): void
    {
        [$estimate, $rawToken] = $this->createAndSendEstimate();

        $response = $this->post(route('services.estimate.decide', ['token' => $rawToken]), [
            'decision' => 'decline',
            'decline_reason' => 'Total price of ₦40,000 is higher than anticipated.',
        ]);

        $response->assertStatus(302);
        $response->assertSessionHas('notice');

        $estimate->refresh();
        $this->assertEquals(ServiceEstimate::STATUS_DECLINED, $estimate->status);
        $this->assertEquals('Total price of ₦40,000 is higher than anticipated.', $estimate->customer_decline_reason);
        $this->assertNotNull($estimate->decision_consumed_at);

        $this->job->refresh();
        $this->assertEquals(ServiceJob::STATUS_AWAITING_DIAGNOSIS_FEE_PAYMENT, $this->job->status);

        // Disclosed diagnosis fee must be formally assessed under DEC-02
        $this->assertDatabaseHas('service_fee_assessments', [
            'service_job_id' => $this->job->id,
            'fee_type' => ServiceFeeAssessment::TYPE_DIAGNOSTIC_FEE_DECLINED,
            'amount_kobo' => 500000, // ₦5,000
            'status' => ServiceFeeAssessment::STATUS_ASSESSED,
        ]);
    }

    public function test_already_decided_estimate_renders_read_only_decision_receipt(): void
    {
        [$estimate, $rawToken] = $this->createAndSendEstimate();

        $this->post(route('services.estimate.decide', ['token' => $rawToken]), [
            'decision' => 'approve',
        ]);

        $response = $this->get(route('services.estimate.show', ['token' => $rawToken]));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/CustomerEstimateReview')
            ->where('isDecided', true)
            ->where('estimate.status', ServiceEstimate::STATUS_APPROVED)
        );
    }
}

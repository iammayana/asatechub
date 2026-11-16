<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\ServiceFeeAssessment;
use App\Models\ServiceIntake;
use App\Models\ServiceJob;
use App\Models\User;
use App\Services\Services\ServiceFeeAssessmentService;
use App\Support\ReferenceGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class OwnerFeeWaiverSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected ServiceJob $job;
    protected ServiceFeeAssessment $assessment;
    protected ServiceFeeAssessmentService $feeService;

    protected function setUp(): void
    {
        parent::setUp();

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
            'customer_name' => 'Waiver Test Customer',
            'customer_email' => 'waiver@example.com',
            'customer_phone' => '08099887766',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Lenovo',
            'device_model' => 'ThinkPad T480',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Liquid spill damage on motherboard.',
            'status' => ServiceJob::STATUS_AWAITING_DIAGNOSIS_FEE_PAYMENT,
            'priority' => ServiceJob::PRIORITY_STANDARD,
            'assigned_technician_id' => $this->technician->id,
            'assigned_at' => now(),
        ]);

        ServiceIntake::create([
            'service_job_id' => $this->job->id,
            'intake_staff_id' => $this->owner->id,
            'physical_condition_notes' => 'Corrosion marks on chassis.',
            'accessories_verified' => 'None.',
            'disclosed_fee_kobo' => 500000, // ₦5,000
            'policy_version' => 'v1.0',
            'policy_text_snapshot' => 'Diagnosis fee of ₦5,000 is absorbed if repair proceeds under DEC-02.',
            'acknowledged_at' => now(),
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        $this->assessment = ServiceFeeAssessment::create([
            'service_job_id' => $this->job->id,
            'fee_type' => ServiceFeeAssessment::TYPE_DIAGNOSTIC_FEE_DECLINED,
            'amount_kobo' => 500000,
            'status' => ServiceFeeAssessment::STATUS_ASSESSED,
            'exceptional_consent_proven' => false,
            'consent_terms_snapshot' => 'Diagnosis fee of ₦5,000 is absorbed if repair proceeds under DEC-02.',
        ]);

        $this->feeService = app(ServiceFeeAssessmentService::class);
    }

    public function test_owner_can_waive_assessed_diagnosis_fee_with_mandatory_reason(): void
    {
        $response = $this->actingAs($this->owner)->post(
            route('admin.services.fees.waive', [
                'reference' => $this->job->reference,
                'assessment' => $this->assessment->id,
            ]),
            [
                'waiver_reason' => 'Customer is a regular university student client; courtesy waiver authorized by Owner.',
            ]
        );

        $response->assertStatus(302);
        $response->assertSessionHas('success');

        $this->assessment->refresh();
        $this->assertEquals(ServiceFeeAssessment::STATUS_WAIVED, $this->assessment->status);
        $this->assertEquals($this->owner->id, $this->assessment->waived_by_id);
        $this->assertEquals('Customer is a regular university student client; courtesy waiver authorized by Owner.', $this->assessment->waiver_reason);
        $this->assertNotNull($this->assessment->waived_at);

        $this->job->refresh();
        $this->assertEquals(ServiceJob::STATUS_AWAITING_COLLECTION, $this->job->status);

        // Audit log must exist
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'service.fee.waived',
            'auditable_type' => ServiceFeeAssessment::class,
            'auditable_id' => $this->assessment->id,
            'user_id' => $this->owner->id,
        ]);
    }

    public function test_sales_staff_is_strictly_forbidden_from_waiving_fee(): void
    {
        $response = $this->actingAs($this->sales)->post(
            route('admin.services.fees.waive', [
                'reference' => $this->job->reference,
                'assessment' => $this->assessment->id,
            ]),
            [
                'waiver_reason' => 'Attempted waiver by Sales representative.',
            ]
        );

        $response->assertStatus(403);

        $this->assessment->refresh();
        $this->assertEquals(ServiceFeeAssessment::STATUS_ASSESSED, $this->assessment->status);
        $this->assertNull($this->assessment->waived_by_id);
    }

    public function test_technician_is_strictly_forbidden_from_waiving_fee(): void
    {
        $response = $this->actingAs($this->technician)->post(
            route('admin.services.fees.waive', [
                'reference' => $this->job->reference,
                'assessment' => $this->assessment->id,
            ]),
            [
                'waiver_reason' => 'Attempted waiver by assigned Technician.',
            ]
        );

        $response->assertStatus(403);

        $this->assessment->refresh();
        $this->assertEquals(ServiceFeeAssessment::STATUS_ASSESSED, $this->assessment->status);
        $this->assertNull($this->assessment->waived_by_id);
    }

    public function test_unauthenticated_or_customer_is_forbidden_from_waiving_fee(): void
    {
        // Unauthenticated guest
        $guestResponse = $this->post(
            route('admin.services.fees.waive', [
                'reference' => $this->job->reference,
                'assessment' => $this->assessment->id,
            ]),
            [
                'waiver_reason' => 'Attempted waiver by guest.',
            ]
        );
        $guestResponse->assertRedirect(route('login'));

        // Customer actor
        $customerResponse = $this->actingAs($this->customer)->post(
            route('admin.services.fees.waive', [
                'reference' => $this->job->reference,
                'assessment' => $this->assessment->id,
            ]),
            [
                'waiver_reason' => 'Attempted waiver by customer.',
            ]
        );
        $customerResponse->assertStatus(403);

        $this->assessment->refresh();
        $this->assertEquals(ServiceFeeAssessment::STATUS_ASSESSED, $this->assessment->status);
    }

    public function test_waiver_requires_mandatory_reason_with_minimum_length(): void
    {
        // Empty reason
        $emptyResponse = $this->actingAs($this->owner)->post(
            route('admin.services.fees.waive', [
                'reference' => $this->job->reference,
                'assessment' => $this->assessment->id,
            ]),
            [
                'waiver_reason' => '',
            ]
        );
        $emptyResponse->assertStatus(302);
        $emptyResponse->assertSessionHasErrors(['waiver_reason']);

        // Reason shorter than 5 characters
        $shortResponse = $this->actingAs($this->owner)->post(
            route('admin.services.fees.waive', [
                'reference' => $this->job->reference,
                'assessment' => $this->assessment->id,
            ]),
            [
                'waiver_reason' => 'No',
            ]
        );
        $shortResponse->assertStatus(302);
        $shortResponse->assertSessionHasErrors(['waiver_reason']);

        $this->assessment->refresh();
        $this->assertEquals(ServiceFeeAssessment::STATUS_ASSESSED, $this->assessment->status);
    }

    public function test_cannot_waive_already_waived_fee(): void
    {
        // First waiver succeeds
        $this->feeService->waiveFee($this->assessment, 'Initial legitimate waiver justification.', $this->owner);
        $this->assessment->refresh();
        $this->assertEquals(ServiceFeeAssessment::STATUS_WAIVED, $this->assessment->status);

        // Second waiver attempt must fail validation
        $response = $this->actingAs($this->owner)->post(
            route('admin.services.fees.waive', [
                'reference' => $this->job->reference,
                'assessment' => $this->assessment->id,
            ]),
            [
                'waiver_reason' => 'Duplicate waiver attempt.',
            ]
        );

        $response->assertStatus(302);
        $response->assertSessionHasErrors(['status']);
    }
}

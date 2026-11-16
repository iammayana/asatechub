<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Mail\ServiceEstimateSentMail;
use App\Models\Role;
use App\Models\ServiceEstimate;
use App\Models\ServiceEstimateItem;
use App\Models\ServiceFeeAssessment;
use App\Models\ServiceIntake;
use App\Models\ServiceJob;
use App\Models\User;
use App\Services\Services\ServiceEstimateService;
use App\Support\ReferenceGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SupplementaryEstimateWorkflowTest extends TestCase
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
            'customer_name' => 'Supplementary Test Customer',
            'customer_email' => 'supp@example.com',
            'customer_phone' => '08022334455',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Apple',
            'device_model' => 'MacBook Pro 14 M1',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'No power after water ingress.',
            'status' => ServiceJob::STATUS_DIAGNOSING,
            'priority' => ServiceJob::PRIORITY_STANDARD,
            'assigned_technician_id' => $this->technician->id,
            'assigned_at' => now(),
        ]);

        ServiceIntake::create([
            'service_job_id' => $this->job->id,
            'intake_staff_id' => $this->owner->id,
            'physical_condition_notes' => 'Minor scuffs on base plate.',
            'accessories_verified' => 'MagSafe charger.',
            'disclosed_fee_kobo' => 500000, // ₦5,000
            'policy_version' => 'v1.0',
            'policy_text_snapshot' => 'Diagnosis fee of ₦5,000 is absorbed if repair proceeds under DEC-02.',
            'acknowledged_at' => now(),
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        $this->estimateService = app(ServiceEstimateService::class);
    }

    protected function setupApprovedInitialEstimate(): ServiceEstimate
    {
        $v1Payload = [
            'valid_until' => now()->addDays(7)->toDateString(),
            'notes_to_customer' => 'Ultrasonic cleaning and primary PMIC power rail repair.',
            'items' => [
                [
                    'item_type' => 'part',
                    'description' => 'ISL9240 Charging Controller IC',
                    'quantity' => 1,
                    'unit_price_kobo' => 2000000, // ₦20,000
                ],
                [
                    'item_type' => 'labour',
                    'description' => 'Board-level micro-soldering and ultrasonic cleaning',
                    'quantity' => 1,
                    'unit_price_kobo' => 2500000, // ₦25,000
                    'is_absorbed_diagnosis' => true,
                ],
            ],
        ];

        $v1Draft = $this->estimateService->createDraftEstimate($this->job, $v1Payload, $this->technician);
        $v1Sent = $this->estimateService->sendEstimate($v1Draft, $this->sales);

        // Customer approves v1
        return $this->estimateService->approveEstimate($v1Sent['raw_token']);
    }

    public function test_technician_can_draft_supplementary_estimate_only_after_initial_estimate_approved(): void
    {
        $v1Approved = $this->setupApprovedInitialEstimate();
        $this->job->refresh();
        $this->assertEquals(ServiceJob::STATUS_IN_REPAIR, $this->job->status);

        $v2Payload = [
            'valid_until' => now()->addDays(5)->toDateString(),
            'notes_to_customer' => 'Secondary fault discovered: Corroded audio daughterboard requires replacement.',
            'items' => [
                [
                    'item_type' => 'part',
                    'description' => 'MacBook Pro Audio Jack & Hall Sensor Flex',
                    'quantity' => 1,
                    'unit_price_kobo' => 1200000, // ₦12,000
                ],
                [
                    'item_type' => 'labour',
                    'description' => 'Audio flex routing and sensor recalibration',
                    'quantity' => 1,
                    'unit_price_kobo' => 500000, // ₦5,000
                ],
            ],
        ];

        $v2Draft = $this->estimateService->createDraftEstimate($this->job, $v2Payload, $this->technician);

        $this->assertEquals(2, $v2Draft->version);
        $this->assertEquals(ServiceEstimate::TYPE_SUPPLEMENTARY, $v2Draft->estimate_type);
        $this->assertEquals(ServiceEstimate::STATUS_DRAFT, $v2Draft->status);
        $this->assertEquals(1700000, $v2Draft->total_payable_kobo); // ₦17,000
        $this->assertCount(2, $v2Draft->items);
    }

    public function test_cannot_create_supplementary_estimate_if_initial_estimate_is_not_approved(): void
    {
        // Initial estimate is created but remains in DRAFT (not approved)
        $v1Payload = [
            'items' => [
                [
                    'item_type' => 'labour',
                    'description' => 'Initial inspection labour',
                    'quantity' => 1,
                    'unit_price_kobo' => 1500000,
                ],
            ],
        ];
        $this->estimateService->createDraftEstimate($this->job, $v1Payload, $this->technician);

        $v2Payload = [
            'items' => [
                [
                    'item_type' => 'part',
                    'description' => 'Premature supplementary part',
                    'quantity' => 1,
                    'unit_price_kobo' => 1000000,
                ],
            ],
        ];

        $this->expectException(ValidationException::class);
        $this->estimateService->createDraftEstimate($this->job, $v2Payload, $this->technician);
    }

    public function test_sales_sends_supplementary_estimate_with_separate_hashed_token(): void
    {
        $this->setupApprovedInitialEstimate();

        $v2Payload = [
            'valid_until' => now()->addDays(5)->toDateString(),
            'notes_to_customer' => 'Supplementary quote for damaged audio flex cable.',
            'items' => [
                [
                    'item_type' => 'part',
                    'description' => 'Replacement audio flex',
                    'quantity' => 1,
                    'unit_price_kobo' => 1500000,
                ],
            ],
        ];

        $v2Draft = $this->estimateService->createDraftEstimate($this->job, $v2Payload, $this->technician);
        $v2Sent = $this->estimateService->sendEstimate($v2Draft, $this->sales);

        $this->assertNotEmpty($v2Sent['raw_token']);
        $this->job->refresh();
        $this->assertEquals(ServiceJob::STATUS_ESTIMATE_SENT, $this->job->status);

        // Customer can review supplementary estimate via public token URL
        $response = $this->get(route('services.estimate.show', ['token' => $v2Sent['raw_token']]));
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/CustomerEstimateReview')
            ->where('estimate.version', 2)
            ->where('estimate.estimate_type', ServiceEstimate::TYPE_SUPPLEMENTARY)
        );
    }

    public function test_customer_approving_supplementary_estimate_increases_total_payable_and_continues_repair(): void
    {
        $this->setupApprovedInitialEstimate();

        $v2Payload = [
            'items' => [
                [
                    'item_type' => 'part',
                    'description' => 'Supplementary Part',
                    'quantity' => 1,
                    'unit_price_kobo' => 1500000, // ₦15,000
                ],
            ],
        ];

        $v2Draft = $this->estimateService->createDraftEstimate($this->job, $v2Payload, $this->technician);
        $v2Sent = $this->estimateService->sendEstimate($v2Draft, $this->sales);

        // Customer approves supplementary estimate
        $response = $this->post(route('services.estimate.decide', ['token' => $v2Sent['raw_token']]), [
            'decision' => 'approve',
        ]);

        $response->assertStatus(302);
        $v2Draft->refresh();
        $this->assertEquals(ServiceEstimate::STATUS_APPROVED, $v2Draft->status);

        $this->job->refresh();
        $this->assertEquals(ServiceJob::STATUS_IN_REPAIR, $this->job->status);
    }

    public function test_customer_declining_supplementary_estimate_preserves_original_approved_work_and_returns_to_in_repair(): void
    {
        $this->setupApprovedInitialEstimate();

        $v2Payload = [
            'items' => [
                [
                    'item_type' => 'part',
                    'description' => 'Optional cosmetic top case replacement',
                    'quantity' => 1,
                    'unit_price_kobo' => 5000000, // ₦50,000
                ],
            ],
        ];

        $v2Draft = $this->estimateService->createDraftEstimate($this->job, $v2Payload, $this->technician);
        $v2Sent = $this->estimateService->sendEstimate($v2Draft, $this->sales);

        // Customer declines supplementary estimate: wants only the original approved repair
        $response = $this->post(route('services.estimate.decide', ['token' => $v2Sent['raw_token']]), [
            'decision' => 'decline',
            'decline_reason' => 'Too expensive; proceed with only initial motherboard repair without cosmetic casing.',
        ]);

        $response->assertStatus(302);
        $v2Draft->refresh();
        $this->assertEquals(ServiceEstimate::STATUS_DECLINED, $v2Draft->status);

        $this->job->refresh();
        // CRITICAL CONTRACT INVARIANT: Job remains in repair! Does NOT transition to declined or awaiting fee payment
        $this->assertEquals(ServiceJob::STATUS_IN_REPAIR, $this->job->status);

        // ZERO fee assessment is created because original work is authorized
        $this->assertEquals(0, ServiceFeeAssessment::where('service_job_id', $this->job->id)->count());
    }
}

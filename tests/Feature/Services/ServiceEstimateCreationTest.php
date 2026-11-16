<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Mail\ServiceEstimateSentMail;
use App\Models\Role;
use App\Models\ServiceEstimate;
use App\Models\ServiceEstimateItem;
use App\Models\ServiceIntake;
use App\Models\ServiceJob;
use App\Models\User;
use App\Services\Services\ServiceEstimateService;
use App\Support\ReferenceGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ServiceEstimateCreationTest extends TestCase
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
            'device_brand' => 'Dell',
            'device_model' => 'XPS 15 9570',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Flickering screen and cracked hinge.',
            'status' => ServiceJob::STATUS_DIAGNOSING,
            'priority' => ServiceJob::PRIORITY_STANDARD,
            'assigned_technician_id' => $this->technician->id,
            'assigned_at' => now(),
        ]);

        ServiceIntake::create([
            'service_job_id' => $this->job->id,
            'intake_staff_id' => $this->owner->id,
            'physical_condition_notes' => 'Cracked display hinge.',
            'accessories_verified' => 'AC adapter.',
            'disclosed_fee_kobo' => 500000, // ₦5,000
            'policy_version' => 'v1.0',
            'policy_text_snapshot' => 'Diagnosis fee of ₦5,000 is absorbed if repair proceeds under DEC-02.',
            'acknowledged_at' => now(),
            'consent_method' => 'in_person_digital_counter_tick',
        ]);

        $this->estimateService = app(ServiceEstimateService::class);
    }

    public function test_draft_estimate_creation_with_itemized_parts_and_labour(): void
    {
        $payload = [
            'valid_until' => now()->addDays(14)->toDateString(),
            'notes_to_customer' => 'Original OEM Dell replacement screen.',
            'items' => [
                [
                    'item_type' => 'part',
                    'description' => 'Dell XPS 15 4K Display Panel',
                    'quantity' => 1,
                    'unit_price_kobo' => 4500000, // ₦45,000
                ],
                [
                    'item_type' => 'labour',
                    'description' => 'Screen Replacement and Hinge Repair Labour',
                    'quantity' => 1,
                    'unit_price_kobo' => 1500000, // ₦15,000
                    'is_absorbed_diagnosis' => true,
                ],
            ],
        ];

        $estimate = $this->estimateService->createDraftEstimate($this->job, $payload, $this->technician);

        $this->assertSame(1, $estimate->version);
        $this->assertSame(ServiceEstimate::TYPE_INITIAL, $estimate->estimate_type);
        $this->assertSame(ServiceEstimate::STATUS_DRAFT, $estimate->status);
        $this->assertSame(4500000, $estimate->parts_subtotal_kobo);
        $this->assertSame(1500000, $estimate->labour_subtotal_kobo);
        $this->assertSame(6000000, $estimate->total_payable_kobo); // ₦60,000
        $this->assertSame(500000, $estimate->absorbed_diagnosis_fee_kobo);
        $this->assertCount(2, $estimate->items);
    }

    public function test_total_payable_calculation_in_integer_kobo_arithmetic(): void
    {
        $payload = [
            'items' => [
                ['item_type' => 'part', 'description' => 'RAM DDR4 16GB', 'quantity' => 2, 'unit_price_kobo' => 1250000], // 2 * ₦12,500 = ₦25,000
                ['item_type' => 'labour', 'description' => 'Installation & Testing', 'quantity' => 1, 'unit_price_kobo' => 500000], // ₦5,000
            ],
        ];

        $estimate = $this->estimateService->createDraftEstimate($this->job, $payload, $this->technician);

        $this->assertSame(2500000, $estimate->parts_subtotal_kobo);
        $this->assertSame(500000, $estimate->labour_subtotal_kobo);
        $this->assertSame(3000000, $estimate->total_payable_kobo); // ₦30,000
    }

    public function test_dec_02_diagnosis_fee_absorption_is_transparently_recorded_without_negative_deductions(): void
    {
        $payload = [
            'items' => [
                ['item_type' => 'labour', 'description' => 'Diagnostics and Circuit Repair', 'quantity' => 1, 'unit_price_kobo' => 2000000],
            ],
        ];

        $estimate = $this->estimateService->createDraftEstimate($this->job, $payload, $this->technician);

        // Under DEC-02, the customer pays ₦20,000. It does NOT subtract ₦5,000 to bill ₦15,000.
        $this->assertSame(2000000, $estimate->total_payable_kobo);
        $this->assertSame(500000, $estimate->absorbed_diagnosis_fee_kobo);
    }

    public function test_dec_02_mandatory_financial_benchmark_example(): void
    {
        // Mandatory benchmark example from Product Owner DEC-02 financial directive:
        // - Parts: ₦35,000 (3,500,000 kobo)
        // - Labour, including diagnosis: ₦25,000 (2,500,000 kobo)
        // - Disclosed diagnostic component within labour: ₦5,000 (500,000 kobo)
        // - Final agreed payable: ₦60,000 (6,000,000 kobo)
        // - Additional deduction: ₦0
        $payload = [
            'valid_until' => now()->addDays(7)->toDateString(),
            'notes_to_customer' => 'Replacement parts and bench repair labour.',
            'items' => [
                [
                    'item_type' => 'part',
                    'description' => 'Replacement part',
                    'quantity' => 1,
                    'unit_price_kobo' => 3500000, // ₦35,000
                ],
                [
                    'item_type' => 'labour',
                    'description' => 'Labour, including diagnostic work',
                    'quantity' => 1,
                    'unit_price_kobo' => 2500000, // ₦25,000
                    'is_absorbed_diagnosis' => true,
                ],
            ],
        ];

        $estimate = $this->estimateService->createDraftEstimate($this->job, $payload, $this->technician);

        // 1. Confirm parts subtotal is exactly ₦35,000
        $this->assertSame(3500000, $estimate->parts_subtotal_kobo);

        // 2. Confirm labour subtotal is exactly ₦25,000 (which absorbs the diagnostic work)
        $this->assertSame(2500000, $estimate->labour_subtotal_kobo);

        // 3. Confirm informational absorbed diagnosis fee is recorded as ₦5,000
        $this->assertSame(500000, $estimate->absorbed_diagnosis_fee_kobo);

        // 4. Confirm total payable equals parts + labour = ₦60,000 with ZERO additional deduction
        $this->assertSame(6000000, $estimate->total_payable_kobo);
        $this->assertSame($estimate->parts_subtotal_kobo + $estimate->labour_subtotal_kobo, $estimate->total_payable_kobo);

        // 5. Explicitly assert that no upfront payment is assumed and no uncollected fee was subtracted
        $additionalDeduction = ($estimate->parts_subtotal_kobo + $estimate->labour_subtotal_kobo) - $estimate->total_payable_kobo;
        $this->assertSame(0, $additionalDeduction);
    }

    public function test_concurrency_safe_pessimistic_version_allocation(): void
    {
        $payload = [
            'items' => [
                ['item_type' => 'labour', 'description' => 'Initial Service', 'quantity' => 1, 'unit_price_kobo' => 1000000],
            ],
        ];

        $est1 = $this->estimateService->createDraftEstimate($this->job, $payload, $this->technician);
        $this->assertSame(1, $est1->version);

        // Approve initial estimate to allow supplementary
        $est1->update(['status' => ServiceEstimate::STATUS_APPROVED]);

        $payload2 = [
            'items' => [
                ['item_type' => 'part', 'description' => 'Extra Thermal Paste', 'quantity' => 1, 'unit_price_kobo' => 200000],
            ],
        ];

        $est2 = $this->estimateService->createDraftEstimate($this->job, $payload2, $this->technician);
        $this->assertSame(2, $est2->version);
        $this->assertSame(ServiceEstimate::TYPE_SUPPLEMENTARY, $est2->estimate_type);
    }

    public function test_financial_evidence_preservation_restrict_on_delete_prevents_cascade_deletion(): void
    {
        $payload = [
            'items' => [
                ['item_type' => 'part', 'description' => 'Keycap replacement', 'quantity' => 1, 'unit_price_kobo' => 100000],
            ],
        ];

        $estimate = $this->estimateService->createDraftEstimate($this->job, $payload, $this->technician);

        // Attempting to delete the parent estimate directly while items exist MUST fail due to restrictOnDelete
        $this->expectException(QueryException::class);
        $estimate->delete();
    }

    public function test_technician_cannot_send_estimate_to_customer_returns_403(): void
    {
        $payload = [
            'items' => [
                ['item_type' => 'labour', 'description' => 'Test', 'quantity' => 1, 'unit_price_kobo' => 100000],
            ],
        ];

        $estimate = $this->estimateService->createDraftEstimate($this->job, $payload, $this->technician);

        $response = $this->actingAs($this->technician)
            ->post("/admin/services/{$this->job->reference}/estimates/{$estimate->id}/send");

        $response->assertStatus(403);
    }

    public function test_staff_can_send_estimate_which_generates_hashed_token_and_dispatches_mail(): void
    {
        $payload = [
            'items' => [
                ['item_type' => 'labour', 'description' => 'Complete System Service', 'quantity' => 1, 'unit_price_kobo' => 2500000],
            ],
        ];

        $estimate = $this->estimateService->createDraftEstimate($this->job, $payload, $this->technician);

        $response = $this->actingAs($this->sales)
            ->post("/admin/services/{$this->job->reference}/estimates/{$estimate->id}/send");

        $response->assertRedirect();
        $estimate->refresh();
        $this->job->refresh();

        $this->assertSame(ServiceEstimate::STATUS_SENT, $estimate->status);
        $this->assertSame(ServiceJob::STATUS_ESTIMATE_SENT, $this->job->status);
        $this->assertNotNull($estimate->decision_token_hash);
        $this->assertSame(64, strlen($estimate->decision_token_hash));
        $this->assertNotNull($estimate->decision_token_expires_at);

        Mail::assertSent(ServiceEstimateSentMail::class, function ($mail) {
            return $mail->hasTo('customer@example.com');
        });
    }
}

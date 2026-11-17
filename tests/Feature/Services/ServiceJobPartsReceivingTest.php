<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Role;
use App\Models\ServiceJob;
use App\Models\ServiceJobPart;
use App\Models\ServicePartReceipt;
use App\Models\User;
use App\Services\Services\ServiceJobPartsService;
use App\Support\ReferenceGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServiceJobPartsReceivingTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected ServiceJob $job;
    protected ServiceJobPartsService $jobPartsService;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician']);

        $this->owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $this->sales = User::factory()->create(['role_id' => $salesRole->id, 'is_active' => true]);
        $this->technician = User::factory()->create(['role_id' => $techRole->id, 'is_active' => true]);
        $this->customer = User::factory()->create(['is_active' => true]);

        $this->job = ServiceJob::create([
            'reference' => ReferenceGenerator::allocateServiceReference(2026),
            'customer_id' => $this->customer->id,
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '08099887766',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Lenovo',
            'device_model' => 'ThinkPad T480',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Damaged keyboard and power jack',
            'status' => ServiceJob::STATUS_DIAGNOSING,
            'priority' => ServiceJob::PRIORITY_STANDARD,
            'assigned_technician_id' => $this->technician->id,
        ]);

        $this->jobPartsService = app(ServiceJobPartsService::class);
    }

    public function test_receiving_undamaged_matching_part_accepts_stock_and_transitions_job(): void
    {
        // 1. Technician requests part
        $jobPart = $this->jobPartsService->requestPart($this->technician, $this->job, [
            'part_name' => 'ThinkPad T480 Backlit Keyboard',
            'quantity_needed' => 1,
            'source_type' => ServiceJobPart::SOURCE_SUPPLIER_ORDER,
        ]);

        // 2. Sales records purchase order from supplier
        $this->jobPartsService->recordSupplierOrder($this->sales, $this->job, $jobPart, [
            'supplier_name' => 'Alaba Tech Hub Vendor',
            'supplier_order_reference' => 'PO-LEN-2026-001',
        ]);
        $jobPart->refresh();
        $this->assertEquals(ServiceJobPart::STATUS_ORDERED, $jobPart->status);
        $this->assertEquals(ServiceJob::STATUS_AWAITING_PARTS, $this->job->fresh()->status);

        // 3. Sales records physical delivery with Stage 2 Quality Inspection (POL-3.3-01)
        $receipt = $this->jobPartsService->recordReceivingInspection($this->sales, $jobPart, [
            'quantity_received' => 1,
            'condition_check' => ServicePartReceipt::CONDITION_MATCHES_SPEC,
            'supplier_invoice_ref' => 'INV-ALB-8832',
        ]);

        $this->assertNotNull($receipt);
        $this->assertEquals(1, $receipt->quantity_accepted);
        $this->assertEquals(0, $receipt->quantity_rejected);
        $this->assertEquals(ServicePartReceipt::CONDITION_MATCHES_SPEC, $receipt->condition_check);

        // Job part status becomes received (ready for fitting)
        $jobPart->refresh();
        $this->assertEquals(ServiceJobPart::STATUS_RECEIVED, $jobPart->status);
        $this->assertEquals(1, $jobPart->quantity_received);

        // All parts fulfilled -> job transitions automatically back to in_repair
        $this->job->refresh();
        $this->assertEquals(ServiceJob::STATUS_IN_REPAIR, $this->job->status);
    }

    public function test_receiving_damaged_part_posts_zero_stock_and_preserves_awaiting_parts(): void
    {
        $jobPart = $this->jobPartsService->requestPart($this->technician, $this->job, [
            'part_name' => 'Lenovo ThinkPad Motherboard',
            'quantity_needed' => 1,
            'source_type' => ServiceJobPart::SOURCE_SUPPLIER_ORDER,
        ]);

        $this->jobPartsService->recordSupplierOrder($this->sales, $this->job, $jobPart, [
            'supplier_name' => 'DHL Express Cargo Delivery',
            'supplier_order_reference' => 'PO-MB-2026-991',
        ]);

        // Inspection finds broken PCB / damaged in transit
        $receipt = $this->jobPartsService->recordReceivingInspection($this->sales, $jobPart, [
            'quantity_received' => 1,
            'condition_check' => ServicePartReceipt::CONDITION_DAMAGED,
            'defect_notes' => 'PCB cracked at mounting bracket near PCIe slot during transit.',
            'action_taken' => 'Rejected and flagged for supplier return',
        ]);

        $this->assertEquals(0, $receipt->quantity_accepted, 'Damaged part must have 0 accepted units');
        $this->assertEquals(1, $receipt->quantity_rejected);

        $jobPart->refresh();
        $this->assertEquals(0, $jobPart->quantity_received, 'Zero usable stock posted');
        $this->assertEquals(ServiceJobPart::STATUS_ORDERED, $jobPart->status, 'Part remains unsatisfied');

        // Job must stay in awaiting_parts
        $this->job->refresh();
        $this->assertEquals(ServiceJob::STATUS_AWAITING_PARTS, $this->job->status);
    }

    public function test_damaged_or_wrong_spec_inspection_requires_defect_notes(): void
    {
        $jobPart = $this->jobPartsService->requestPart($this->technician, $this->job, [
            'part_name' => 'Type-C Daughterboard',
            'quantity_needed' => 1,
            'source_type' => ServiceJobPart::SOURCE_SUPPLIER_ORDER,
        ]);
        $this->jobPartsService->recordSupplierOrder($this->sales, $this->job, $jobPart, [
            'supplier_name' => 'Test Vendor',
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Defect notes are mandatory');

        // Attempting to record damaged condition without defect notes must fail validation
        $this->jobPartsService->recordReceivingInspection($this->sales, $jobPart, [
            'quantity_received' => 1,
            'condition_check' => ServicePartReceipt::CONDITION_DAMAGED,
            'defect_notes' => '', // Empty!
        ]);
    }

    public function test_short_quantity_delivery_records_partial_receipt(): void
    {
        $jobPart = $this->jobPartsService->requestPart($this->technician, $this->job, [
            'part_name' => '16GB DDR4 RAM Modules',
            'quantity_needed' => 3,
            'source_type' => ServiceJobPart::SOURCE_SUPPLIER_ORDER,
        ]);
        $this->jobPartsService->recordSupplierOrder($this->sales, $this->job, $jobPart, [
            'supplier_name' => 'Memory Wholesaler',
        ]);

        // Supplier delivers only 2 out of 3 units
        $receipt = $this->jobPartsService->recordReceivingInspection($this->sales, $jobPart, [
            'quantity_received' => 2,
            'quantity_accepted' => 2,
            'condition_check' => ServicePartReceipt::CONDITION_SHORT_QUANTITY,
            'defect_notes' => 'Supplier split shipment: 1 module remaining on backorder',
        ]);

        $this->assertEquals(2, $receipt->quantity_accepted);
        $this->assertEquals(0, $receipt->quantity_rejected);

        $jobPart->refresh();
        $this->assertEquals(2, $jobPart->quantity_received);
        $this->assertEquals(ServiceJobPart::STATUS_ORDERED, $jobPart->status, 'Part remains ordered until all 3 received');
        $this->assertEquals(ServiceJob::STATUS_AWAITING_PARTS, $this->job->fresh()->status);
    }

    public function test_technician_cannot_record_receiving_inspection(): void
    {
        $jobPart = $this->jobPartsService->requestPart($this->technician, $this->job, [
            'part_name' => 'Cooling Fan Assembly',
            'quantity_needed' => 1,
            'source_type' => ServiceJobPart::SOURCE_SUPPLIER_ORDER,
        ]);
        $this->jobPartsService->recordSupplierOrder($this->sales, $this->job, $jobPart, [
            'supplier_name' => 'Parts Distro',
        ]);

        $response = $this->actingAs($this->technician)->post(
            route('admin.services.parts.receive', ['reference' => $this->job->reference, 'part' => $jobPart->id]),
            [
                'quantity_received' => 1,
                'condition_check' => ServicePartReceipt::CONDITION_MATCHES_SPEC,
            ]
        );

        $response->assertForbidden();
    }
}

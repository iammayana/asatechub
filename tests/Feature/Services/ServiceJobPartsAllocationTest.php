<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Role;
use App\Models\ServiceEstimate;
use App\Models\ServiceEstimateItem;
use App\Models\ServiceJob;
use App\Models\ServiceJobPart;
use App\Models\User;
use App\Models\WorkshopPart;
use App\Models\WorkshopPartMovement;
use App\Services\Services\ServiceJobPartsService;
use App\Support\ReferenceGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServiceJobPartsAllocationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected ServiceJob $jobA;
    protected ServiceJob $jobB;
    protected WorkshopPart $screenPart;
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

        // Create initial Workshop Part: On Hand = 10, Allocated = 0, Available = 10
        $this->screenPart = WorkshopPart::create([
            'name' => '15.6 FHD IPS Screen',
            'part_number' => 'WSP-SCR-156-FHD-ALLOC',
            'category' => WorkshopPart::CATEGORY_LAPTOPS,
            'unit_of_measure' => 'piece',
            'on_hand' => 10,
            'allocated' => 0,
            'low_stock_threshold' => 2,
            'cost_price_kobo' => 2800000,
            'selling_price_kobo' => 3500000,
            'movement_version' => 1,
        ]);

        // Create Service Jobs
        $this->jobA = ServiceJob::create([
            'reference' => ReferenceGenerator::allocateServiceReference(2026),
            'customer_id' => $this->customer->id,
            'customer_name' => 'Customer A',
            'customer_email' => 'customera@example.com',
            'customer_phone' => '08011112222',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'Latitude 5400',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Cracked LCD screen',
            'status' => ServiceJob::STATUS_DIAGNOSING,
            'priority' => ServiceJob::PRIORITY_STANDARD,
            'assigned_technician_id' => $this->technician->id,
        ]);

        $this->jobB = ServiceJob::create([
            'reference' => ReferenceGenerator::allocateServiceReference(2026),
            'customer_id' => $this->customer->id,
            'customer_name' => 'Customer B',
            'customer_email' => 'customerb@example.com',
            'customer_phone' => '08033334444',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'HP',
            'device_model' => 'ProBook 450 G7',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Screen flickering',
            'status' => ServiceJob::STATUS_DIAGNOSING,
            'priority' => ServiceJob::PRIORITY_STANDARD,
            'assigned_technician_id' => $this->technician->id,
        ]);

        $this->jobPartsService = app(ServiceJobPartsService::class);
    }

    public function test_sequential_inventory_balances_and_allocation_arithmetic(): void
    {
        // 1. Initial State: On Hand = 10, Allocated = 0, Available = 10
        $this->assertEquals(10, $this->screenPart->on_hand);
        $this->assertEquals(0, $this->screenPart->allocated);
        $this->assertEquals(10, $this->screenPart->available);

        // 2. Request part for Job A (2 units needed)
        $partA = $this->jobPartsService->requestPart($this->technician, $this->jobA, [
            'part_name' => '15.6 FHD IPS Screen',
            'quantity_needed' => 2,
            'source_type' => ServiceJobPart::SOURCE_WORKSHOP_STOCK,
            'customer_summary_reason' => 'Damaged screen replacement',
        ]);

        $this->assertEquals(ServiceJobPart::STATUS_NEEDED, $partA->status);
        $this->jobA->refresh();
        $this->assertEquals(ServiceJob::STATUS_AWAITING_PARTS, $this->jobA->status, 'Job must transition to awaiting_parts');

        // 3. Allocate 2 units from Workshop Part to Job A
        $this->jobPartsService->allocateStockedPart($this->sales, $this->jobA, $partA, $this->screenPart->id, 2);

        $this->screenPart->refresh();
        $this->assertEquals(10, $this->screenPart->on_hand, 'On hand must NOT change upon allocation');
        $this->assertEquals(2, $this->screenPart->allocated, 'Allocated must increment to 2');
        $this->assertEquals(8, $this->screenPart->available, 'Available must be 10 - 2 = 8');

        $partA->refresh();
        $this->assertEquals(ServiceJobPart::STATUS_ALLOCATED, $partA->status);
        $this->assertEquals(2, $partA->quantity_allocated);

        // Verify allocation movement logged
        $allocMovement = WorkshopPartMovement::where('workshop_part_id', $this->screenPart->id)
            ->where('movement_type', WorkshopPartMovement::TYPE_JOB_ALLOCATION)
            ->latest('id')
            ->first();
        $this->assertNotNull($allocMovement);
        $this->assertEquals(0, $allocMovement->delta_on_hand);
        $this->assertEquals(2, $allocMovement->delta_allocated);
        $this->assertEquals(10, $allocMovement->after_on_hand);
        $this->assertEquals(2, $allocMovement->after_allocated);

        // Job status after all required parts are allocated -> transitions back to in_repair
        $this->jobA->refresh();
        $this->assertEquals(ServiceJob::STATUS_IN_REPAIR, $this->jobA->status);

        // Setup approved estimate for Job A so supplementary estimate gate passes
        $estimateA = ServiceEstimate::create([
            'service_job_id' => $this->jobA->id,
            'version' => 1,
            'status' => ServiceEstimate::STATUS_APPROVED,
            'parts_subtotal_kobo' => 7000000,
            'labour_subtotal_kobo' => 1500000,
            'total_payable_kobo' => 8500000,
            'created_by_id' => $this->owner->id,
            'approved_at' => now(),
        ]);
        $estItem = ServiceEstimateItem::create([
            'service_estimate_id' => $estimateA->id,
            'item_type' => ServiceEstimateItem::TYPE_PART,
            'description' => '15.6 FHD IPS Screen Replacement',
            'quantity' => 2,
            'unit_price_kobo' => 3500000,
            'total_price_kobo' => 7000000,
            'is_mandatory' => true,
        ]);
        $partA->update(['service_estimate_item_id' => $estItem->id]);

        // 4. Job A fits 2 units to hardware:
        // SIMULTANEOUS ATOMIC DECREMENT: on_hand -= 2 (becomes 8), allocated -= 2 (becomes 0)
        // Available remains 8! (Δ Available = 0, no double decrement)
        $this->jobPartsService->markPartFitted($this->technician, $this->jobA, $partA, 2);

        $this->screenPart->refresh();
        $this->assertEquals(8, $this->screenPart->on_hand, 'On hand must decrement to 8 upon physical fitting');
        $this->assertEquals(0, $this->screenPart->allocated, 'Allocated must decrement to 0 upon physical fitting');
        $this->assertEquals(8, $this->screenPart->available, 'Available must remain 8 - NO DOUBLE DECREMENT!');

        $partA->refresh();
        $this->assertEquals(ServiceJobPart::STATUS_FITTED, $partA->status);
        $this->assertEquals(2, $partA->quantity_fitted);

        // Verify fitting movement logged
        $fitMovement = WorkshopPartMovement::where('workshop_part_id', $this->screenPart->id)
            ->where('movement_type', WorkshopPartMovement::TYPE_JOB_FITTED)
            ->latest('id')
            ->first();
        $this->assertNotNull($fitMovement);
        $this->assertEquals(-2, $fitMovement->delta_on_hand);
        $this->assertEquals(-2, $fitMovement->delta_allocated);
        $this->assertEquals(8, $fitMovement->after_on_hand);
        $this->assertEquals(0, $fitMovement->after_allocated);

        // 5. Job B requests 3 units and allocates them:
        // On hand = 8, Allocated = 3, Available = 5
        $partB = $this->jobPartsService->requestPart($this->technician, $this->jobB, [
            'part_name' => '15.6 FHD IPS Screen',
            'quantity_needed' => 3,
            'source_type' => ServiceJobPart::SOURCE_WORKSHOP_STOCK,
        ]);
        $this->jobPartsService->allocateStockedPart($this->sales, $this->jobB, $partB, $this->screenPart->id, 3);

        $this->screenPart->refresh();
        $this->assertEquals(8, $this->screenPart->on_hand);
        $this->assertEquals(3, $this->screenPart->allocated);
        $this->assertEquals(5, $this->screenPart->available);

        // 6. Job B releases / removes the part:
        // Releasing 3 units back to shelf -> Allocated returns to 0, Available returns to 8
        $this->jobPartsService->removePart($this->sales, $this->jobB, $partB, 'Customer canceled screen upgrade');

        $this->screenPart->refresh();
        $this->assertEquals(8, $this->screenPart->on_hand);
        $this->assertEquals(0, $this->screenPart->allocated);
        $this->assertEquals(8, $this->screenPart->available);

        $partB->refresh();
        $this->assertEquals(ServiceJobPart::STATUS_REMOVED, $partB->status);
    }

    public function test_allocating_more_than_available_throws_validation_exception(): void
    {
        // ScreenPart has on_hand 10, allocated 0, available 10
        $part = $this->jobPartsService->requestPart($this->technician, $this->jobA, [
            'part_name' => '15.6 FHD IPS Screen',
            'quantity_needed' => 15,
            'source_type' => ServiceJobPart::SOURCE_WORKSHOP_STOCK,
        ]);

        $this->expectException(ValidationException::class);
        $this->jobPartsService->allocateStockedPart($this->sales, $this->jobA, $part, $this->screenPart->id, 15);
    }

    public function test_cannot_fit_part_without_approved_estimate_coverage(): void
    {
        // Allocate part to Job B without creating an approved estimate item
        $part = $this->jobPartsService->requestPart($this->technician, $this->jobB, [
            'part_name' => 'Unquoted High-End GPU',
            'quantity_needed' => 1,
            'source_type' => ServiceJobPart::SOURCE_WORKSHOP_STOCK,
        ]);

        $gpuPart = WorkshopPart::create([
            'name' => 'Unquoted High-End GPU',
            'part_number' => 'WSP-GPU-TEST-01',
            'category' => WorkshopPart::CATEGORY_LAPTOPS,
            'unit_of_measure' => 'piece',
            'on_hand' => 2,
            'allocated' => 0,
            'low_stock_threshold' => 1,
            'cost_price_kobo' => 5000000,
            'selling_price_kobo' => 7000000,
            'movement_version' => 1,
        ]);

        $this->jobPartsService->allocateStockedPart($this->owner, $this->jobB, $part, $gpuPart->id, 1);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("not covered by an approved customer estimate");

        // Attempting to fit unquoted part -> blocked by Supplementary Estimate Gate
        $this->jobPartsService->markPartFitted($this->technician, $this->jobB, $part, 1);
    }
}

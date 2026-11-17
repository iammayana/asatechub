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
use App\Services\Services\ServiceJobPartsService;
use App\Support\ReferenceGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class TechnicianJobPartsSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $assignedTech;
    protected User $unassignedTech;
    protected User $customer;
    protected ServiceJob $job;
    protected WorkshopPart $workshopPart;
    protected ServiceJobPartsService $jobPartsService;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician']);

        $this->owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $this->assignedTech = User::factory()->create(['role_id' => $techRole->id, 'is_active' => true, 'name' => 'Assigned Tech']);
        $this->unassignedTech = User::factory()->create(['role_id' => $techRole->id, 'is_active' => true, 'name' => 'Unassigned Tech']);
        $this->customer = User::factory()->create(['is_active' => true]);

        $this->job = ServiceJob::create([
            'reference' => ReferenceGenerator::allocateServiceReference(2026),
            'customer_id' => $this->customer->id,
            'customer_name' => 'Security Test Customer',
            'customer_email' => 'techsec@example.com',
            'customer_phone' => '08055667788',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'Latitude 7490',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'No display output',
            'status' => ServiceJob::STATUS_DIAGNOSING,
            'priority' => ServiceJob::PRIORITY_STANDARD,
            'assigned_technician_id' => $this->assignedTech->id,
        ]);

        $this->workshopPart = WorkshopPart::create([
            'name' => '14.0 FHD IPS Screen',
            'part_number' => 'WSP-SCR-140-FHD',
            'category' => WorkshopPart::CATEGORY_LAPTOPS,
            'unit_of_measure' => 'piece',
            'on_hand' => 5,
            'allocated' => 0,
            'low_stock_threshold' => 1,
            'cost_price_kobo' => 2200000,
            'selling_price_kobo' => 3000000,
            'movement_version' => 1,
        ]);

        $this->jobPartsService = app(ServiceJobPartsService::class);
    }

    public function test_assigned_technician_can_request_parts_for_assigned_job(): void
    {
        $response = $this->actingAs($this->assignedTech)->post(
            route('admin.technician.parts.request', ['job' => $this->job->id]),
            [
                'part_name' => '14.0 FHD IPS Screen',
                'spec_compatibility' => '30-pin eDP connector for Dell Latitude 7490',
                'quantity_needed' => 1,
                'stocked_part_id' => $this->workshopPart->id,
            ]
        );

        $response->assertRedirect();
        $this->assertDatabaseHas('service_job_parts', [
            'service_job_id' => $this->job->id,
            'part_name' => '14.0 FHD IPS Screen',
            'requested_by_id' => $this->assignedTech->id,
        ]);
    }

    public function test_unassigned_technician_cannot_request_parts_for_job(): void
    {
        $response = $this->actingAs($this->unassignedTech)->post(
            route('admin.technician.parts.request', ['job' => $this->job->id]),
            [
                'part_name' => '14.0 FHD IPS Screen',
                'spec_compatibility' => 'Testing unauthorized access',
                'quantity_needed' => 1,
            ]
        );

        $response->assertForbidden();
    }

    public function test_assigned_technician_can_mark_part_fitted_when_ready_and_quoted(): void
    {
        // 1. Create part and allocate it
        $jobPart = $this->jobPartsService->requestPart($this->assignedTech, $this->job, [
            'part_name' => '14.0 FHD IPS Screen',
            'quantity_needed' => 1,
            'source_type' => ServiceJobPart::SOURCE_WORKSHOP_STOCK,
        ]);
        $this->jobPartsService->allocateStockedPart($this->owner, $this->job, $jobPart, $this->workshopPart->id, 1);

        // 2. Setup approved estimate
        $estimate = ServiceEstimate::create([
            'service_job_id' => $this->job->id,
            'version' => 1,
            'status' => ServiceEstimate::STATUS_APPROVED,
            'parts_subtotal_kobo' => 3000000,
            'labour_subtotal_kobo' => 1000000,
            'total_payable_kobo' => 4000000,
            'created_by_id' => $this->owner->id,
            'approved_at' => now(),
        ]);
        $estItem = ServiceEstimateItem::create([
            'service_estimate_id' => $estimate->id,
            'item_type' => ServiceEstimateItem::TYPE_PART,
            'description' => '14.0 FHD IPS Screen Replacement',
            'quantity' => 1,
            'unit_price_kobo' => 3000000,
            'total_price_kobo' => 3000000,
            'is_mandatory' => true,
        ]);
        $jobPart->update(['service_estimate_item_id' => $estItem->id]);

        // 3. Assigned tech marks fitted
        $response = $this->actingAs($this->assignedTech)->post(
            route('admin.technician.parts.fit', ['job' => $this->job->id, 'part' => $jobPart->id]),
            ['quantity' => 1]
        );

        $response->assertRedirect();
        $jobPart->refresh();
        $this->assertEquals(ServiceJobPart::STATUS_FITTED, $jobPart->status);
        $this->assertEquals(1, $jobPart->quantity_fitted);
        $this->assertEquals($this->assignedTech->id, $jobPart->fitted_by_id);
    }

    public function test_unassigned_technician_cannot_mark_part_fitted(): void
    {
        $jobPart = $this->jobPartsService->requestPart($this->assignedTech, $this->job, [
            'part_name' => '14.0 FHD IPS Screen',
            'quantity_needed' => 1,
            'source_type' => ServiceJobPart::SOURCE_WORKSHOP_STOCK,
        ]);
        $this->jobPartsService->allocateStockedPart($this->owner, $this->job, $jobPart, $this->workshopPart->id, 1);

        $response = $this->actingAs($this->unassignedTech)->post(
            route('admin.technician.parts.fit', ['job' => $this->job->id, 'part' => $jobPart->id]),
            ['quantity' => 1]
        );

        $response->assertForbidden();
    }

    public function test_supplementary_estimate_gate_blocks_fitting_unquoted_part(): void
    {
        // Unquoted part allocated
        $jobPart = $this->jobPartsService->requestPart($this->assignedTech, $this->job, [
            'part_name' => 'Unquoted Secondary Heatsink',
            'quantity_needed' => 1,
            'source_type' => ServiceJobPart::SOURCE_WORKSHOP_STOCK,
        ]);
        $this->jobPartsService->allocateStockedPart($this->owner, $this->job, $jobPart, $this->workshopPart->id, 1);

        // Attempting to mark fitted without approved estimate item must fail
        $response = $this->actingAs($this->assignedTech)->post(
            route('admin.technician.parts.fit', ['job' => $this->job->id, 'part' => $jobPart->id]),
            ['quantity' => 1]
        );

        $response->assertSessionHasErrors(['part']);
        $jobPart->refresh();
        $this->assertNotEquals(ServiceJobPart::STATUS_FITTED, $jobPart->status);
    }
}

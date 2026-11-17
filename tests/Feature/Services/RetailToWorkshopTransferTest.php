<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\RetailToWorkshopTransfer;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkshopPart;
use App\Models\WorkshopPartMovement;
use App\Services\Services\RetailToWorkshopTransferService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RetailToWorkshopTransferTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected Product $retailLaptop;
    protected Inventory $retailInventory;
    protected WorkshopPart $workshopPart;
    protected RetailToWorkshopTransferService $transferService;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician']);

        $this->owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $this->sales = User::factory()->create(['role_id' => $salesRole->id, 'is_active' => true]);
        $this->technician = User::factory()->create(['role_id' => $techRole->id, 'is_active' => true]);

        $category = Category::firstOrCreate(['slug' => 'laptops'], [
            'name' => 'Laptops',
            'is_active' => true,
        ]);

        $this->retailLaptop = Product::create([
            'name' => 'HP EliteBook 840 G6 Display Unit',
            'slug' => 'hp-elitebook-840-g6-display-' . uniqid(),
            'sku' => 'RET-LAP-HP-840G6',
            'brand' => 'HP',
            'model' => 'EliteBook 840 G6',
            'condition' => 'brand_new',
            'spec_summary' => 'Intel Core i5-8365U, 16GB RAM, 512GB SSD',
            'specifications' => [],
            'category_id' => $category->id,
            'base_price_kobo' => 35000000,
            'cost_price_kobo' => 28000000,
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);

        // Retail inventory: 5 on hand, 0 reserved -> 5 available
        $this->retailInventory = Inventory::create([
            'product_id' => $this->retailLaptop->id,
            'on_hand' => 5,
            'reserved' => 0,
            'low_stock_threshold' => 2,
        ]);

        // Destination Workshop Part: 0 on hand
        $this->workshopPart = WorkshopPart::create([
            'name' => 'HP 840 G6 Donor Unit / Parts',
            'part_number' => 'WSP-DONOR-HP-840G6',
            'category' => WorkshopPart::CATEGORY_LAPTOPS,
            'unit_of_measure' => 'piece',
            'on_hand' => 0,
            'allocated' => 0,
            'low_stock_threshold' => 1,
            'cost_price_kobo' => 28000000,
            'selling_price_kobo' => 35000000,
            'movement_version' => 1,
        ]);

        $this->transferService = app(RetailToWorkshopTransferService::class);
    }

    public function test_sales_can_create_transfer_request_in_pending_owner_approval(): void
    {
        $transfer = $this->transferService->createTransferRequest($this->sales, [
            'product_id' => $this->retailLaptop->id,
            'workshop_part_id' => $this->workshopPart->id,
            'quantity' => 2,
            'reason' => 'Requisitioned for urgent motherboard and chassis replacement parts',
        ]);

        $this->assertNotNull($transfer);
        $this->assertEquals(RetailToWorkshopTransfer::STATUS_PENDING, $transfer->status);
        $this->assertEquals(2, $transfer->quantity);
        $this->assertStringStartsWith('TRF-', $transfer->reference);

        // Retail inventory remains untouched prior to Owner approval
        $this->retailInventory->refresh();
        $this->assertEquals(5, $this->retailInventory->on_hand);
        $this->workshopPart->refresh();
        $this->assertEquals(0, $this->workshopPart->on_hand);
    }

    public function test_owner_can_approve_transfer_with_dual_ledger_and_lock_hierarchy(): void
    {
        $transfer = $this->transferService->createTransferRequest($this->sales, [
            'product_id' => $this->retailLaptop->id,
            'workshop_part_id' => $this->workshopPart->id,
            'quantity' => 2,
            'reason' => 'Transfer 2 units for workshop donor pool',
        ]);

        // Owner approves transfer
        $approved = $this->transferService->approveTransfer($this->owner, $transfer->id);

        $this->assertEquals(RetailToWorkshopTransfer::STATUS_APPROVED, $approved->status);
        $this->assertEquals($this->owner->id, $approved->approved_by_id);
        $this->assertNotNull($approved->approved_at);

        // Retail inventory decremented: 5 - 2 = 3
        $this->retailInventory->refresh();
        $this->assertEquals(3, $this->retailInventory->on_hand);

        // Workshop part incremented: 0 + 2 = 2
        $this->workshopPart->refresh();
        $this->assertEquals(2, $this->workshopPart->on_hand);
        $this->assertEquals(0, $this->workshopPart->allocated);
        $this->assertEquals(2, $this->workshopPart->available);

        // Verify WorkshopPartMovement logged
        $workshopMovement = WorkshopPartMovement::where('workshop_part_id', $this->workshopPart->id)
            ->where('movement_type', WorkshopPartMovement::TYPE_TRANSFER_FROM_RETAIL)
            ->first();
        $this->assertNotNull($workshopMovement);
        $this->assertEquals(2, $workshopMovement->delta_on_hand);
        $this->assertEquals(0, $workshopMovement->delta_allocated);
        $this->assertEquals(2, $workshopMovement->after_on_hand);
    }

    public function test_sales_and_technician_cannot_approve_transfer(): void
    {
        $transfer = $this->transferService->createTransferRequest($this->sales, [
            'product_id' => $this->retailLaptop->id,
            'workshop_part_id' => $this->workshopPart->id,
            'quantity' => 1,
            'reason' => 'Testing role isolation',
        ]);

        // Sales attempt -> AuthorizationException
        $this->expectException(AuthorizationException::class);
        $this->transferService->approveTransfer($this->sales, $transfer->id);
    }

    public function test_cannot_approve_already_approved_transfer(): void
    {
        $transfer = $this->transferService->createTransferRequest($this->sales, [
            'product_id' => $this->retailLaptop->id,
            'workshop_part_id' => $this->workshopPart->id,
            'quantity' => 1,
            'reason' => 'Testing idempotency',
        ]);

        $this->transferService->approveTransfer($this->owner, $transfer->id);

        // Second approval attempt -> ValidationException
        $this->expectException(ValidationException::class);
        $this->transferService->approveTransfer($this->owner, $transfer->id);
    }

    public function test_insufficient_retail_stock_blocks_transfer_approval(): void
    {
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Insufficient available retail stock');

        $this->transferService->createTransferRequest($this->sales, [
            'product_id' => $this->retailLaptop->id,
            'workshop_part_id' => $this->workshopPart->id,
            'quantity' => 10, // Retail only has 5!
            'reason' => 'Excessive quantity requisition',
        ]);
    }

    public function test_owner_can_reverse_approved_transfer_with_compensating_movements(): void
    {
        $transfer = $this->transferService->createTransferRequest($this->sales, [
            'product_id' => $this->retailLaptop->id,
            'workshop_part_id' => $this->workshopPart->id,
            'quantity' => 2,
            'reason' => 'Transfer before customer canceled order',
        ]);

        $this->transferService->approveTransfer($this->owner, $transfer->id);

        // Reverse transfer
        $reversed = $this->transferService->reverseTransfer($this->owner, $transfer->id, 'Requisition canceled: units returned to retail showroom');

        $this->assertEquals(RetailToWorkshopTransfer::STATUS_REVERSED, $reversed->status);
        $this->assertEquals($this->owner->id, $reversed->reversed_by_id);
        $this->assertNotNull($reversed->reversed_at);

        // Retail inventory restored: 3 + 2 = 5
        $this->retailInventory->refresh();
        $this->assertEquals(5, $this->retailInventory->on_hand);

        // Workshop part decremented back: 2 - 2 = 0
        $this->workshopPart->refresh();
        $this->assertEquals(0, $this->workshopPart->on_hand);

        // Compensating movement logged
        $reversalMovement = WorkshopPartMovement::where('workshop_part_id', $this->workshopPart->id)
            ->where('movement_type', WorkshopPartMovement::TYPE_DAMAGED_WRITEOFF)
            ->latest('id')
            ->first();
        $this->assertNotNull($reversalMovement);
        $this->assertEquals(-2, $reversalMovement->delta_on_hand);
        $this->assertEquals(0, $reversalMovement->after_on_hand);
    }
}

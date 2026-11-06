<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockAlert;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockIn;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminInventoryOperationsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Category $category;
    protected Product $product;
    protected Inventory $inventory;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales', 'description' => 'Sales']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician', 'description' => 'Technician']);

        $this->owner = User::factory()->create([
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        $this->sales = User::factory()->create([
            'role_id' => $salesRole->id,
            'is_active' => true,
        ]);

        $this->technician = User::factory()->create([
            'role_id' => $techRole->id,
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'role_id' => null,
            'is_active' => true,
        ]);

        $this->category = Category::create([
            'name' => 'Laptops & Workstations',
            'slug' => 'laptops-workstations-' . uniqid(),
            'is_active' => true,
            'display_order' => 1,
        ]);

        $this->product = Product::create([
            'category_id' => $this->category->id,
            'name' => 'HP EliteBook 840 G8',
            'slug' => 'hp-elitebook-840-g8-' . uniqid(),
            'sku' => 'HPE-840G8-' . rand(100, 999),
            'brand' => 'HP',
            'model' => 'EliteBook 840 G8',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i7, 16GB RAM, 512GB SSD',
            'specifications' => ['ram' => '16GB', 'storage' => '512GB SSD'],
            'base_price_kobo' => 65000000,
            'cost_price_kobo' => 55000000,
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
            'created_by_staff_id' => $this->owner->id,
        ]);

        $this->inventory = Inventory::create([
            'product_id' => $this->product->id,
            'on_hand' => 15,
            'reserved' => 3,
            'low_stock_threshold' => 5,
            'movement_version' => 1,
        ]);
    }

    public function test_owner_can_receive_immediate_stock_crediting_on_hand_and_logging_movement(): void
    {
        $response = $this->actingAs($this->owner)
            ->post('/admin/inventory/restock/immediate', [
                'product_id' => $this->product->id,
                'quantity' => 10,
                'supplier_cost_naira' => '550000',
                'supplier_name' => 'HP Authorized Distributor',
                'delivery_reference' => 'WB-99482',
                'notes' => 'Received sealed cartons in excellent condition.',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->inventory->refresh();
        $this->assertSame(25, $this->inventory->on_hand);
        $this->assertSame(3, $this->inventory->reserved);
        $this->assertSame(2, $this->inventory->movement_version);

        $stockIn = StockIn::where('product_id', $this->product->id)->latest('id')->first();
        $this->assertNotNull($stockIn);
        $this->assertSame('approved', $stockIn->status);
        $this->assertSame(10, $stockIn->quantity_received);
        $this->assertSame(55000000, $stockIn->supplier_cost_kobo);
        $this->assertSame('HP Authorized Distributor', $stockIn->supplier_name);
        $this->assertSame('WB-99482', $stockIn->delivery_reference);
        $this->assertStringStartsWith('REC-', $stockIn->reference);

        $movement = InventoryMovement::where('product_id', $this->product->id)->latest('id')->first();
        $this->assertNotNull($movement);
        $this->assertSame('physical', $movement->movement_type);
        $this->assertSame('restock', $movement->reason);
        $this->assertSame(10, $movement->delta_on_hand);
        $this->assertSame(0, $movement->delta_reserved);
        $this->assertSame(15, $movement->before_on_hand);
        $this->assertSame(25, $movement->after_on_hand);
        $this->assertSame($stockIn->reference, $movement->reference_id);
    }

    public function test_sales_cannot_receive_immediate_stock(): void
    {
        $response = $this->actingAs($this->sales)
            ->post('/admin/inventory/restock/immediate', [
                'product_id' => $this->product->id,
                'quantity' => 5,
            ]);

        $response->assertForbidden();

        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand);
    }

    public function test_sales_can_record_pending_delivery_without_crediting_on_hand(): void
    {
        $response = $this->actingAs($this->sales)
            ->post('/admin/inventory/restock/pending', [
                'product_id' => $this->product->id,
                'quantity' => 8,
                'supplier_name' => 'Kaduna Computer Mart',
                'delivery_reference' => 'KCM-4491',
                'notes' => 'Driver delivered 8 units. Outer packaging verified.',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        // On-hand remains 15! Not credited yet!
        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand);

        $stockIn = StockIn::where('product_id', $this->product->id)->latest('id')->first();
        $this->assertNotNull($stockIn);
        $this->assertSame('pending_approval', $stockIn->status);
        $this->assertSame(8, $stockIn->quantity_received);
        $this->assertNull($stockIn->supplier_cost_kobo);
        $this->assertSame($this->sales->id, $stockIn->created_by_staff_id);
    }

    public function test_owner_can_approve_pending_delivery_crediting_on_hand(): void
    {
        $this->actingAs($this->sales)
            ->post('/admin/inventory/restock/pending', [
                'product_id' => $this->product->id,
                'quantity' => 6,
                'supplier_name' => 'Mainland Tech Wholesale',
            ]);

        $stockIn = StockIn::where('product_id', $this->product->id)->latest('id')->firstOrFail();
        $this->assertSame('pending_approval', $stockIn->status);

        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/restock/{$stockIn->id}/approve", [
                'notes' => 'Verified against delivery note and supplier invoice.',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->inventory->refresh();
        $this->assertSame(21, $this->inventory->on_hand); // 15 + 6 = 21

        $stockIn->refresh();
        $this->assertSame('approved', $stockIn->status);
        $this->assertSame($this->owner->id, $stockIn->approved_by_staff_id);
        $this->assertNotNull($stockIn->approved_at);

        $movement = InventoryMovement::where('product_id', $this->product->id)->latest('id')->first();
        $this->assertNotNull($movement);
        $this->assertSame(6, $movement->delta_on_hand);
        $this->assertSame(21, $movement->after_on_hand);
    }

    public function test_sales_cannot_approve_pending_delivery(): void
    {
        $this->actingAs($this->sales)
            ->post('/admin/inventory/restock/pending', [
                'product_id' => $this->product->id,
                'quantity' => 4,
                'supplier_name' => 'Test Supplier',
            ]);

        $stockIn = StockIn::where('product_id', $this->product->id)->latest('id')->firstOrFail();

        $response = $this->actingAs($this->sales)
            ->post("/admin/inventory/restock/{$stockIn->id}/approve");

        $response->assertForbidden();

        $stockIn->refresh();
        $this->assertSame('pending_approval', $stockIn->status);

        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand);
    }

    public function test_owner_can_reject_pending_delivery_without_crediting_on_hand(): void
    {
        $this->actingAs($this->sales)
            ->post('/admin/inventory/restock/pending', [
                'product_id' => $this->product->id,
                'quantity' => 5,
                'supplier_name' => 'Faulty Batch Supplier',
            ]);

        $stockIn = StockIn::where('product_id', $this->product->id)->latest('id')->firstOrFail();

        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/restock/{$stockIn->id}/reject", [
                'reason' => 'Cartons wet upon unboxing. Returned with delivery driver.',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand); // Never credited

        $stockIn->refresh();
        $this->assertSame('rejected', $stockIn->status);
        $this->assertSame($this->owner->id, $stockIn->approved_by_staff_id);
        $this->assertStringContainsString('Cartons wet', $stockIn->notes);
    }

    public function test_restock_queue_shows_deliveries_and_hides_cost_from_sales(): void
    {
        StockIn::create([
            'reference' => 'REC-20261106-1111',
            'product_id' => $this->product->id,
            'quantity_received' => 10,
            'supplier_name' => 'Confidential Distributor',
            'supplier_cost_kobo' => 45000000,
            'status' => 'pending_approval',
            'created_by_staff_id' => $this->sales->id,
        ]);

        // Sales inspects queue: cost must NOT be present
        $responseSales = $this->actingAs($this->sales)->get('/admin/inventory/restock-queue');
        $responseSales->assertOk();
        $responseSales->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Inventory/RestockQueue')
            ->where('canApprove', false)
            ->has('deliveries.data', 1, fn (Assert $item) => $item
                ->where('reference', 'REC-20261106-1111')
                ->where('supplier_cost_formatted', null) // Strictly hidden from Sales
                ->etc()
            )
        );

        // Owner inspects queue: cost IS present
        $responseOwner = $this->actingAs($this->owner)->get('/admin/inventory/restock-queue');
        $responseOwner->assertOk();
        $responseOwner->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Inventory/RestockQueue')
            ->where('canApprove', true)
            ->has('deliveries.data', 1, fn (Assert $item) => $item
                ->where('reference', 'REC-20261106-1111')
                ->where('supplier_cost_formatted', '₦450,000') // Visible to Owner
                ->etc()
            )
        );
    }

    public function test_owner_can_record_damage_write_off_reducing_on_hand(): void
    {
        $response = $this->actingAs($this->owner)
            ->post('/admin/inventory/damage', [
                'product_id' => $this->product->id,
                'quantity' => 2,
                'reason' => 'Dropped by customer during display handling. Unrepairable screen crack.',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->inventory->refresh();
        $this->assertSame(13, $this->inventory->on_hand); // 15 - 2 = 13
        $this->assertSame(3, $this->inventory->reserved);

        $movement = InventoryMovement::where('product_id', $this->product->id)->latest('id')->first();
        $this->assertNotNull($movement);
        $this->assertSame('physical', $movement->movement_type);
        $this->assertSame('damaged', $movement->reason);
        $this->assertSame(-2, $movement->delta_on_hand);
        $this->assertSame(13, $movement->after_on_hand);
    }

    public function test_sales_cannot_record_damage_write_off(): void
    {
        $response = $this->actingAs($this->sales)
            ->post('/admin/inventory/damage', [
                'product_id' => $this->product->id,
                'quantity' => 1,
                'reason' => 'Sales staff attempt to write off.',
            ]);

        $response->assertForbidden();

        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand);
    }

    public function test_damage_write_off_cannot_exceed_available_stock(): void
    {
        // On hand = 15, Reserved = 3. Available = 12.
        // Trying to write off 13 must fail validation!
        $response = $this->actingAs($this->owner)
            ->post('/admin/inventory/damage', [
                'product_id' => $this->product->id,
                'quantity' => 13,
                'reason' => 'Trying to write off more than available.',
            ]);

        $response->assertSessionHasErrors(['quantity']);

        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand);
    }

    public function test_sales_can_create_draft_stock_count_session(): void
    {
        $response = $this->actingAs($this->sales)
            ->post('/admin/inventory/counts');

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $count = StockCount::latest('id')->first();
        $this->assertNotNull($count);
        $this->assertSame(StockCount::STATUS_DRAFT, $count->status);
        $this->assertStringStartsWith('STK-', $count->count_reference);
        $this->assertSame($this->sales->id, $count->created_by_staff_id);

        $this->assertDatabaseHas('stock_count_items', [
            'stock_count_id' => $count->id,
            'product_id' => $this->product->id,
            'snapshot_on_hand' => 15,
            'snapshot_reserved' => 3,
            'counted_quantity' => 15,
            'difference' => 0,
        ]);
    }

    public function test_sales_can_record_physical_counts_with_difference(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $response = $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 14, // 1 missing unit
                'reason_code' => 'stocktake_correction',
                'notes' => '1 unit unaccounted for on display rack.',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $item = StockCountItem::where('stock_count_id', $count->id)
            ->where('product_id', $this->product->id)
            ->firstOrFail();

        $this->assertSame(14, $item->counted_quantity);
        $this->assertSame(-1, $item->difference);
        $this->assertSame('stocktake_correction', $item->reason_code);
    }

    public function test_sales_can_submit_stock_count_for_review(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $response = $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $count->refresh();
        $this->assertSame(StockCount::STATUS_SUBMITTED, $count->status);
        $this->assertNotNull($count->submitted_at);
    }

    public function test_sales_cannot_approve_stock_count(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        $response = $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response->assertForbidden();

        $count->refresh();
        $this->assertSame(StockCount::STATUS_SUBMITTED, $count->status);
    }

    public function test_owner_can_approve_stock_count_reconciling_discrepancy(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        // Counted 18 instead of 15 (found 3 extra in warehouse)
        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 18,
                'reason_code' => 'delivery_received',
                'notes' => 'Found unlogged carton from earlier delivery.',
            ]);

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve", [
                'review_notes' => 'Approved after cross-checking warehouse back shelf.',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $count->refresh();
        $this->assertSame(StockCount::STATUS_APPROVED, $count->status);
        $this->assertSame($this->owner->id, $count->reviewed_by_staff_id);
        $this->assertNotNull($count->reviewed_at);

        $this->inventory->refresh();
        $this->assertSame(18, $this->inventory->on_hand); // Reconciled from 15 to 18

        $movement = InventoryMovement::where('product_id', $this->product->id)
            ->where('reason', 'count_adjustment')
            ->latest('id')
            ->first();

        $this->assertNotNull($movement);
        $this->assertSame('reconciliation', $movement->movement_type);
        $this->assertSame(3, $movement->delta_on_hand);
        $this->assertSame($count->count_reference, $movement->reference_id);
    }

    public function test_stock_count_approval_fails_if_adjustment_breaches_reservations(): void
    {
        // On hand = 15, Reserved = 3
        // If counted quantity is 2 (difference -13) -> new on_hand would be 2 < 3 reserved!
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 2,
                'reason_code' => 'stocktake_correction',
            ]);

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response->assertSessionHasErrors(['approval']);

        $count->refresh();
        $this->assertSame(StockCount::STATUS_SUBMITTED, $count->status); // Remains submitted, not approved

        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand); // Stock remains protected
    }

    public function test_owner_rejecting_stock_count_leaves_stock_unmodified(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/reject", [
                'reason' => 'Discrepancies too large. Physical recount required on Monday.',
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $count->refresh();
        $this->assertSame(StockCount::STATUS_REJECTED, $count->status);

        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand);
    }

    public function test_low_stock_alert_acknowledgment(): void
    {
        $alert = StockAlert::create([
            'alertable_type' => Product::class,
            'alertable_id' => $this->product->id,
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 5,
            'metric_at_breach' => 2,
            'status' => StockAlert::STATUS_NEW,
        ]);

        $response = $this->actingAs($this->sales)
            ->post("/admin/inventory/alerts/{$alert->id}/acknowledge");

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $alert->refresh();
        $this->assertSame(StockAlert::STATUS_ACKNOWLEDGED, $alert->status);
        $this->assertSame($this->sales->id, $alert->acknowledged_by_staff_id);
        $this->assertNotNull($alert->acknowledged_at);
    }

    public function test_inventory_movements_history_is_read_only_and_filterable(): void
    {
        InventoryMovement::create([
            'product_id' => $this->product->id,
            'movement_type' => 'physical',
            'inventory_version' => 1,
            'delta_on_hand' => 5,
            'delta_reserved' => 0,
            'before_on_hand' => 10,
            'after_on_hand' => 15,
            'before_reserved' => 3,
            'after_reserved' => 3,
            'reason' => 'restock',
            'reference_id' => 'REC-2026-8888',
            'staff_id' => $this->owner->id,
        ]);

        $response = $this->actingAs($this->sales)
            ->get('/admin/inventory/movements?search=REC-2026-8888&type=physical&reason=restock')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Inventory/Movements')
                ->has('movements.data', 1, fn (Assert $item) => $item
                    ->where('reference_id', 'REC-2026-8888')
                    ->where('movement_type', 'physical')
                    ->where('reason', 'restock')
                    ->where('delta_on_hand', 5)
                    ->etc()
                )
            );
    }

    public function test_stock_count_approval_fails_if_intervening_owner_immediate_restock_occurred(): void
    {
        // 1. Sales creates stock count session
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        // 2. Physical count recorded
        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 16, // difference +1
                'reason_code' => 'stocktake_correction',
            ]);

        // 3. Submit session
        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        // 4. Intervening physical movement: Owner receives immediate restock of 5 items
        $this->actingAs($this->owner)
            ->post('/admin/inventory/restock/immediate', [
                'product_id' => $this->product->id,
                'quantity' => 5,
                'supplier_cost_naira' => '500000',
                'supplier_name' => 'HP Distributor',
            ]);

        $this->inventory->refresh();
        $this->assertSame(20, $this->inventory->on_hand);

        // 5. Owner attempts to approve count session -> MUST FAIL CLOSED
        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response->assertSessionHasErrors(['approval']);
        $errorMsg = session('errors')->first('approval');
        $this->assertStringContainsString('was modified after snapshot capture', $errorMsg);
        $this->assertStringContainsString('Recount required', $errorMsg);

        $count->refresh();
        $this->assertSame(StockCount::STATUS_SUBMITTED, $count->status);

        $this->inventory->refresh();
        $this->assertSame(20, $this->inventory->on_hand); // Stock remains protected at 20
    }

    public function test_stock_count_approval_fails_if_intervening_approved_sales_restock_occurred(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 16,
                'reason_code' => 'stocktake_correction',
            ]);

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        // Sales logs pending delivery, Owner approves it
        $this->actingAs($this->sales)
            ->post('/admin/inventory/restock/pending', [
                'product_id' => $this->product->id,
                'quantity' => 10,
                'supplier_name' => 'Supplier X',
            ]);
        $stockIn = StockIn::latest('id')->firstOrFail();

        $this->actingAs($this->owner)
            ->post("/admin/inventory/restock/{$stockIn->id}/approve");

        $this->inventory->refresh();
        $this->assertSame(25, $this->inventory->on_hand);

        // Attempting to approve count must fail closed
        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response->assertSessionHasErrors(['approval']);
        $this->assertStringContainsString('Recount required', session('errors')->first('approval'));

        $this->inventory->refresh();
        $this->assertSame(25, $this->inventory->on_hand);
    }

    public function test_stock_count_approval_fails_if_intervening_damage_write_off_occurred(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 16,
                'reason_code' => 'stocktake_correction',
            ]);

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        // Intervening damage write-off
        $this->actingAs($this->owner)
            ->post('/admin/inventory/damage', [
                'product_id' => $this->product->id,
                'quantity' => 2,
                'reason' => 'Dropped display panel cracked.',
            ]);

        $this->inventory->refresh();
        $this->assertSame(13, $this->inventory->on_hand);

        // Approval fails closed
        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response->assertSessionHasErrors(['approval']);
        $this->assertStringContainsString('Recount required', session('errors')->first('approval'));

        $this->inventory->refresh();
        $this->assertSame(13, $this->inventory->on_hand);
    }

    public function test_stock_count_approval_succeeds_with_intervening_order_reservation_if_stock_sufficient(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 14, // difference -1
                'reason_code' => 'stocktake_correction',
            ]);

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        // Customer online order placed (reservation only, delta_on_hand == 0)
        // Reserved changes from 3 to 7 (+4). On hand stays 15.
        $this->inventory->update(['reserved' => 7, 'movement_version' => 2]);
        InventoryMovement::create([
            'product_id' => $this->product->id,
            'movement_type' => 'reservation',
            'inventory_version' => 2,
            'delta_on_hand' => 0,
            'delta_reserved' => 4,
            'before_on_hand' => 15,
            'after_on_hand' => 15,
            'before_reserved' => 3,
            'after_reserved' => 7,
            'reason' => 'order_reserved',
            'reference_id' => 'ASH-20261106-9999',
            'staff_id' => null,
        ]);

        // Owner approves count session: new on_hand = 14 >= 7 reserved. Succeeds!
        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $count->refresh();
        $this->assertSame(StockCount::STATUS_APPROVED, $count->status);

        $this->inventory->refresh();
        $this->assertSame(14, $this->inventory->on_hand);
        $this->assertSame(7, $this->inventory->reserved);
    }

    public function test_stock_count_approval_fails_if_intervening_reservation_causes_shortage(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 6, // difference -9
                'reason_code' => 'damaged_faulty',
            ]);

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        // Customer orders increase reserved to 8. On hand is still 15.
        // If approved, new on_hand would be 15 - 9 = 6 < 8 reserved!
        $this->inventory->update(['reserved' => 8, 'movement_version' => 2]);
        InventoryMovement::create([
            'product_id' => $this->product->id,
            'movement_type' => 'reservation',
            'inventory_version' => 2,
            'delta_on_hand' => 0,
            'delta_reserved' => 5,
            'before_on_hand' => 15,
            'after_on_hand' => 15,
            'before_reserved' => 3,
            'after_reserved' => 8,
            'reason' => 'order_reserved',
            'reference_id' => 'ASH-20261106-9998',
            'staff_id' => null,
        ]);

        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response->assertSessionHasErrors(['approval']);
        $this->assertStringContainsString('would violate active customer reservations', session('errors')->first('approval'));

        $count->refresh();
        $this->assertSame(StockCount::STATUS_SUBMITTED, $count->status);

        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand);
    }

    public function test_restock_approval_is_idempotent_and_rejects_consecutive_approvals(): void
    {
        $this->actingAs($this->sales)
            ->post('/admin/inventory/restock/pending', [
                'product_id' => $this->product->id,
                'quantity' => 5,
                'supplier_name' => 'Distributor A',
            ]);

        $stockIn = StockIn::latest('id')->firstOrFail();
        $this->assertSame(StockIn::STATUS_PENDING, $stockIn->status);

        // First approval
        $response1 = $this->actingAs($this->owner)
            ->post("/admin/inventory/restock/{$stockIn->id}/approve");

        $response1->assertRedirect();
        $response1->assertSessionHas('success');

        $this->inventory->refresh();
        $this->assertSame(20, $this->inventory->on_hand); // 15 + 5

        $stockIn->refresh();
        $this->assertSame(StockIn::STATUS_APPROVED, $stockIn->status);

        // Second approval attempt (concurrency / duplicate click)
        $response2 = $this->actingAs($this->owner)
            ->post("/admin/inventory/restock/{$stockIn->id}/approve");

        $response2->assertSessionHasErrors(['delivery']);
        $this->assertStringContainsString("is in 'approved' status", session('errors')->first('delivery'));

        $this->inventory->refresh();
        $this->assertSame(20, $this->inventory->on_hand); // NOT double credited
    }

    public function test_restock_approval_race_against_rejection(): void
    {
        $this->actingAs($this->sales)
            ->post('/admin/inventory/restock/pending', [
                'product_id' => $this->product->id,
                'quantity' => 8,
                'supplier_name' => 'Distributor B',
            ]);

        $stockIn = StockIn::latest('id')->firstOrFail();

        // Rejection occurs first
        $response1 = $this->actingAs($this->owner)
            ->post("/admin/inventory/restock/{$stockIn->id}/reject", [
                'reason' => 'Damaged carton in transit.',
            ]);

        $response1->assertRedirect();
        $response1->assertSessionHas('success');

        $stockIn->refresh();
        $this->assertSame(StockIn::STATUS_REJECTED, $stockIn->status);

        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand);

        // Competing approval attempt on already rejected record
        $response2 = $this->actingAs($this->owner)
            ->post("/admin/inventory/restock/{$stockIn->id}/approve");

        $response2->assertSessionHasErrors(['delivery']);
        $this->assertStringContainsString("is in 'rejected' status", session('errors')->first('delivery'));

        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand);
    }

    public function test_stock_count_approval_is_idempotent_and_rejects_second_approval(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 18, // difference +3
                'reason_code' => 'delivery_received',
            ]);

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        // First approval
        $response1 = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response1->assertRedirect();
        $response1->assertSessionHas('success');

        $this->inventory->refresh();
        $this->assertSame(18, $this->inventory->on_hand);

        $count->refresh();
        $this->assertSame(StockCount::STATUS_APPROVED, $count->status);

        // Second approval attempt
        $response2 = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response2->assertSessionHasErrors(['approval']);
        $this->assertStringContainsString('Only submitted sessions can be approved', session('errors')->first('approval'));

        $this->inventory->refresh();
        $this->assertSame(18, $this->inventory->on_hand); // NOT double adjusted
    }

    public function test_stock_count_approval_fails_if_intervening_order_fulfillment_occurred(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 15,
            ]);

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        // Simulate intervening order fulfillment: physical deduction of 2 units
        $this->inventory->refresh();
        $this->inventory->on_hand -= 2;
        $this->inventory->reserved = max(0, $this->inventory->reserved - 2);
        $this->inventory->movement_version += 1;
        $this->inventory->save();

        InventoryMovement::create([
            'product_id' => $this->product->id,
            'movement_type' => 'physical',
            'inventory_version' => $this->inventory->movement_version,
            'delta_on_hand' => -2,
            'delta_reserved' => -2,
            'before_on_hand' => 15,
            'after_on_hand' => 13,
            'before_reserved' => 2,
            'after_reserved' => 0,
            'reason' => 'order_fulfilled',
            'reference_id' => 'ORD-TEST-FULFILL',
            'staff_id' => $this->owner->id,
            'notes' => 'Fulfillment dispatch',
        ]);

        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response->assertSessionHasErrors(['approval']);
        $this->assertStringContainsString('was modified after snapshot capture', session('errors')->first('approval'));

        $this->inventory->refresh();
        $this->assertSame(13, $this->inventory->on_hand);
    }

    public function test_stock_count_approval_succeeds_with_intervening_order_cancellation_release(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 17, // variance +2
                'reason_code' => 'delivery_received',
            ]);

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        // Simulate intervening reservation release: delta_on_hand = 0, delta_reserved = -1
        $this->inventory->refresh();
        $this->inventory->reserved -= 1;
        $this->inventory->movement_version += 1;
        $this->inventory->save();

        InventoryMovement::create([
            'product_id' => $this->product->id,
            'movement_type' => 'reservation',
            'inventory_version' => $this->inventory->movement_version,
            'delta_on_hand' => 0,
            'delta_reserved' => -1,
            'before_on_hand' => 15,
            'after_on_hand' => 15,
            'before_reserved' => 2,
            'after_reserved' => 1,
            'reason' => 'order_cancelled',
            'reference_id' => 'ORD-CANCEL-REL',
            'staff_id' => null,
            'notes' => 'Customer cancellation release',
        ]);

        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->inventory->refresh();
        $this->assertSame(17, $this->inventory->on_hand);
        $this->assertSame(2, $this->inventory->reserved);
    }

    public function test_stock_count_approval_fails_if_intervening_physical_movements_net_to_zero_difference(): void
    {
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 15,
            ]);

        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$count->count_reference}/submit");

        // 1. Intervening restock (+2 on-hand)
        $this->inventory->refresh();
        $this->inventory->on_hand += 2;
        $this->inventory->movement_version += 1;
        $this->inventory->save();

        InventoryMovement::create([
            'product_id' => $this->product->id,
            'movement_type' => 'physical',
            'inventory_version' => $this->inventory->movement_version,
            'delta_on_hand' => 2,
            'delta_reserved' => 0,
            'before_on_hand' => 15,
            'after_on_hand' => 17,
            'before_reserved' => 2,
            'after_reserved' => 2,
            'reason' => 'restock',
            'reference_id' => 'REC-INTERV-01',
            'staff_id' => $this->owner->id,
            'notes' => 'Intervening restock',
        ]);

        // 2. Intervening damage write-off (-2 on-hand) -> nets back to 15!
        $this->inventory->refresh();
        $this->inventory->on_hand -= 2;
        $this->inventory->movement_version += 1;
        $this->inventory->save();

        InventoryMovement::create([
            'product_id' => $this->product->id,
            'movement_type' => 'physical',
            'inventory_version' => $this->inventory->movement_version,
            'delta_on_hand' => -2,
            'delta_reserved' => 0,
            'before_on_hand' => 17,
            'after_on_hand' => 15,
            'before_reserved' => 2,
            'after_reserved' => 2,
            'reason' => 'damaged',
            'reference_id' => null,
            'staff_id' => $this->owner->id,
            'notes' => 'Intervening damage write-off',
        ]);

        $this->assertSame(15, $this->inventory->on_hand, 'Live on-hand is identical to snapshot on-hand');

        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$count->count_reference}/approve");

        $response->assertSessionHasErrors(['approval']);
        $this->assertStringContainsString('was modified after snapshot capture', session('errors')->first('approval'));

        $this->inventory->refresh();
        $this->assertSame(15, $this->inventory->on_hand);
    }

    public function test_stock_count_approval_fails_if_intervening_prior_stock_count_reconciliation_occurred(): void
    {
        // Session A
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $countA = StockCount::latest('id')->firstOrFail();

        // Session B (also captures snapshot at on_hand = 15)
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $countB = StockCount::latest('id')->firstOrFail();

        // Count and submit Session A (+3 units)
        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$countA->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 18,
                'reason_code' => 'stocktake_correction',
            ]);
        $this->actingAs($this->sales)->post("/admin/inventory/counts/{$countA->count_reference}/submit");

        // Owner approves Session A -> reconciles stock 15 -> 18
        $this->actingAs($this->owner)->post("/admin/inventory/counts/{$countA->count_reference}/approve");
        $this->inventory->refresh();
        $this->assertSame(18, $this->inventory->on_hand);

        // Count and submit Session B
        $this->actingAs($this->sales)
            ->post("/admin/inventory/counts/{$countB->count_reference}/items", [
                'product_id' => $this->product->id,
                'counted_quantity' => 16,
                'reason_code' => 'stocktake_correction',
            ]);
        $this->actingAs($this->sales)->post("/admin/inventory/counts/{$countB->count_reference}/submit");

        // Owner tries to approve Session B -> MUST fail closed because Session A reconciled stock in between
        $response = $this->actingAs($this->owner)
            ->post("/admin/inventory/counts/{$countB->count_reference}/approve");

        $response->assertSessionHasErrors(['approval']);
        $this->assertStringContainsString('was modified after snapshot capture', session('errors')->first('approval'));
    }

    public function test_stock_count_creation_fails_closed_when_eligible_products_exceed_session_limit(): void
    {
        // Bulk insert 501 products with inventories
        $now = now();
        $newProducts = [];
        for ($i = 1; $i <= 501; $i++) {
            $newProducts[] = [
                'category_id' => $this->category->id,
                'name' => "Bulk Product {$i}",
                'slug' => "bulk-product-{$i}-" . uniqid(),
                'sku' => "BLK-{$i}-" . uniqid(),
                'brand' => 'ASATECHUB',
                'model' => 'Standard',
                'condition' => 'brand_new',
                'spec_summary' => 'Bulk spec',
                'specifications' => json_encode(['bulk' => true]),
                'base_price_kobo' => 1000000,
                'is_published' => true,
                'is_archived' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        Product::insert($newProducts);

        $insertedProducts = Product::where('brand', 'ASATECHUB')->get();
        $newInventories = [];
        foreach ($insertedProducts as $p) {
            $newInventories[] = [
                'product_id' => $p->id,
                'on_hand' => 10,
                'reserved' => 0,
                'low_stock_threshold' => 2,
                'movement_version' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        Inventory::insert($newInventories);

        $sessionCountBefore = StockCount::count();

        // Attempt to start a count session -> must fail closed because > 500 eligible products
        $response = $this->actingAs($this->sales)->post('/admin/inventory/counts');

        $response->assertSessionHasErrors(['catalog']);
        $this->assertStringContainsString('exceeds the maximum supported single-session limit of 500', session('errors')->first('catalog'));
        $this->assertSame($sessionCountBefore, StockCount::count(), 'Zero sessions created on capacity breach');
    }

    public function test_stock_count_snapshot_includes_archived_products_holding_positive_physical_stock(): void
    {
        $archivedProduct = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Archived Legacy Server',
            'slug' => 'archived-legacy-server-' . uniqid(),
            'sku' => 'SRV-ARCH-' . rand(100, 999),
            'brand' => 'Dell',
            'model' => 'PowerEdge',
            'condition' => 'certified_refurbished',
            'spec_summary' => 'Legacy server in warehouse',
            'specifications' => ['type' => 'rack'],
            'base_price_kobo' => 30000000,
            'is_published' => false,
            'is_archived' => true,
        ]);

        Inventory::create([
            'product_id' => $archivedProduct->id,
            'on_hand' => 7, // Positive physical stock on shelf!
            'reserved' => 0,
            'low_stock_threshold' => 2,
            'movement_version' => 1,
        ]);

        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $snapshotItem = StockCountItem::where('stock_count_id', $count->id)
            ->where('product_id', $archivedProduct->id)
            ->first();

        $this->assertNotNull($snapshotItem, 'Archived product holding on-hand stock must be included in stocktake snapshot.');
        $this->assertSame(7, $snapshotItem->snapshot_on_hand);
    }

    public function test_immediate_restock_blocks_rapid_duplicate_submission_with_same_delivery_reference(): void
    {
        $deliveryRef = 'WAYBILL-DUPE-TEST-88';

        // 1. First immediate restock (+5 units)
        $response1 = $this->actingAs($this->owner)->post('/admin/inventory/restock/immediate', [
            'product_id' => $this->product->id,
            'quantity' => 5,
            'supplier_name' => 'Dupe Test Supplier',
            'delivery_reference' => $deliveryRef,
            'supplier_cost_naira' => '250000',
        ]);

        $response1->assertRedirect();
        $response1->assertSessionHas('success');

        $this->inventory->refresh();
        $this->assertSame(20, $this->inventory->on_hand);

        // 2. Second rapid duplicate submission with identical delivery reference
        $response2 = $this->actingAs($this->owner)->post('/admin/inventory/restock/immediate', [
            'product_id' => $this->product->id,
            'quantity' => 5,
            'supplier_name' => 'Dupe Test Supplier',
            'delivery_reference' => $deliveryRef,
            'supplier_cost_naira' => '250000',
        ]);

        $response2->assertSessionHasErrors(['delivery_reference']);
        $this->assertStringContainsString('Duplicate submission detected', session('errors')->first('delivery_reference'));

        // On-hand balance MUST NOT be double credited
        $this->inventory->refresh();
        $this->assertSame(20, $this->inventory->on_hand, 'On-hand must remain 20, not double-credited to 25');
    }

    public function test_complete_17_route_authorization_matrix(): void
    {
        // Setup fixtures for route parameters
        $this->actingAs($this->sales)->post('/admin/inventory/counts');
        $count = StockCount::latest('id')->firstOrFail();

        $this->actingAs($this->sales)
            ->post('/admin/inventory/restock/pending', [
                'product_id' => $this->product->id,
                'quantity' => 2,
                'supplier_name' => 'Matrix Test Supplier',
            ]);
        $stockIn = StockIn::latest('id')->firstOrFail();

        $alert = StockAlert::create([
            'alertable_type' => Product::class,
            'alertable_id' => $this->product->id,
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 5,
            'metric_at_breach' => 2,
            'status' => StockAlert::STATUS_NEW,
        ]);

        $routes = [
            // [Method, URI, Payload, OwnerExpected, SalesExpected]
            ['GET', '/admin/inventory', [], 200, 200],
            ['GET', '/admin/inventory/restock-queue', [], 200, 200],
            ['POST', '/admin/inventory/restock/immediate', ['product_id' => $this->product->id, 'quantity' => 1, 'supplier_cost_naira' => '1000', 'supplier_name' => 'Supplier'], 302, 403],
            ['POST', '/admin/inventory/restock/pending', ['product_id' => $this->product->id, 'quantity' => 1, 'supplier_name' => 'Supplier'], 302, 302],
            ['POST', "/admin/inventory/restock/{$stockIn->id}/approve", [], 302, 403],
            ['POST', "/admin/inventory/restock/{$stockIn->id}/reject", ['reason' => 'Test'], 302, 403],
            ['POST', '/admin/inventory/damage', ['product_id' => $this->product->id, 'quantity' => 1, 'reason' => 'Test damage reason'], 302, 403],
            ['GET', '/admin/inventory/counts', [], 200, 200],
            ['POST', '/admin/inventory/counts', [], 302, 302],
            ['GET', "/admin/inventory/counts/{$count->count_reference}", [], 200, 200],
            ['POST', "/admin/inventory/counts/{$count->count_reference}/items", ['product_id' => $this->product->id, 'counted_quantity' => 15], 302, 302],
            ['POST', "/admin/inventory/counts/{$count->count_reference}/submit", [], 302, 302],
            ['POST', "/admin/inventory/counts/{$count->count_reference}/approve", [], 302, 403],
            ['POST', "/admin/inventory/counts/{$count->count_reference}/reject", ['reason' => 'Test'], 302, 403],
            ['GET', '/admin/inventory/alerts', [], 200, 200],
            ['POST', "/admin/inventory/alerts/{$alert->id}/acknowledge", [], 302, 302],
            ['GET', '/admin/inventory/movements', [], 200, 200],
        ];

        $this->assertCount(17, $routes, 'Must test exactly 17 registered inventory routes.');

        foreach ($routes as [$method, $uri, $payload, $ownerStatus, $salesStatus]) {
            // 1. Technician MUST be 403
            $techRes = $this->actingAs($this->technician)->call($method, $uri, $payload);
            $this->assertSame(403, $techRes->status(), "Technician should be 403 on {$method} {$uri}");

            // 2. Customer MUST be 403
            $custRes = $this->actingAs($this->customer)->call($method, $uri, $payload);
            $this->assertSame(403, $custRes->status(), "Customer should be 403 on {$method} {$uri}");

            // 3. Guest MUST be redirected to login (302)
            auth()->logout();
            $guestRes = $this->call($method, $uri, $payload);
            $this->assertSame(302, $guestRes->status(), "Guest should be 302 redirect on {$method} {$uri}");
            $this->assertStringContainsString('/login', (string) $guestRes->headers->get('Location'));

            // 4. Sales role boundary check
            $salesRes = $this->actingAs($this->sales)->call($method, $uri, $payload);
            $this->assertSame($salesStatus, $salesRes->status(), "Sales expected {$salesStatus} on {$method} {$uri}, got {$salesRes->status()}");

            // 5. Owner role access check
            $ownerRes = $this->actingAs($this->owner)->call($method, $uri, $payload);
            $this->assertSame($ownerStatus, $ownerRes->status(), "Owner expected {$ownerStatus} on {$method} {$uri}, got {$ownerRes->status()}");
        }
    }

    public function test_route_mutations_enforce_database_state_integrity(): void
    {
        $this->inventory->refresh();
        $initialOnHand = $this->inventory->on_hand;
        $initialStockInsCount = StockIn::count();
        $initialMovementsCount = InventoryMovement::count();
        $initialAuditCount = AuditLog::count();

        // 1. Unauthorized Technician mutation attempt -> must NOT mutate database
        $techRes = $this->actingAs($this->technician)->post('/admin/inventory/restock/immediate', [
            'product_id' => $this->product->id,
            'quantity' => 5,
            'supplier_name' => 'Unauthorized Supplier',
        ]);
        $techRes->assertStatus(403);

        $this->inventory->refresh();
        $this->assertSame($initialOnHand, $this->inventory->on_hand, 'On-hand must not change on forbidden technician request');
        $this->assertSame($initialStockInsCount, StockIn::count(), 'Zero StockIn records created on forbidden technician request');
        $this->assertSame($initialMovementsCount, InventoryMovement::count(), 'Zero movements created on forbidden technician request');

        // 2. Unauthorized Sales immediate restock attempt -> must NOT mutate database
        $salesRes = $this->actingAs($this->sales)->post('/admin/inventory/restock/immediate', [
            'product_id' => $this->product->id,
            'quantity' => 5,
            'supplier_name' => 'Unauthorized Supplier',
        ]);
        $salesRes->assertStatus(403);

        $this->inventory->refresh();
        $this->assertSame($initialOnHand, $this->inventory->on_hand, 'On-hand must not change on forbidden sales immediate restock');
        $this->assertSame($initialStockInsCount, StockIn::count(), 'Zero StockIn records created on forbidden sales request');

        // 3. Authorized Owner immediate restock -> MUST mutate database atomically
        $ownerRes = $this->actingAs($this->owner)->post('/admin/inventory/restock/immediate', [
            'product_id' => $this->product->id,
            'quantity' => 3,
            'supplier_name' => 'Authorized Owner Supplier',
            'delivery_reference' => 'DEL-INTEGRITY-01',
            'supplier_cost_naira' => '150000',
        ]);
        $ownerRes->assertRedirect();
        $ownerRes->assertSessionHas('success');

        $this->inventory->refresh();
        $this->assertSame($initialOnHand + 3, $this->inventory->on_hand, 'On-hand must increase by exactly 3 on authorized owner restock');
        $this->assertSame($initialStockInsCount + 1, StockIn::count(), 'StockIn record must be created');
        $this->assertSame($initialMovementsCount + 1, InventoryMovement::count(), 'Physical movement must be recorded');
        $this->assertSame($initialAuditCount + 1, AuditLog::count(), 'Audit log must be recorded');

        $latestMovement = InventoryMovement::latest('id')->firstOrFail();
        $this->assertSame('physical', $latestMovement->movement_type);
        $this->assertSame('restock', $latestMovement->reason);
        $this->assertSame(3, $latestMovement->delta_on_hand);
        $this->assertSame($this->owner->id, $latestMovement->staff_id);

        $latestAudit = AuditLog::latest('id')->firstOrFail();
        $this->assertSame('inventory.restock_received', $latestAudit->action);
        $this->assertSame($this->owner->id, $latestAudit->user_id);
    }

    public function test_inventory_movement_eloquent_guards_prevent_model_and_builder_mutations(): void
    {
        // 1. Create a physical movement via legitimate restock
        $this->actingAs($this->owner)->post('/admin/inventory/restock/immediate', [
            'product_id' => $this->product->id,
            'quantity' => 2,
            'supplier_name' => 'Immutability Test Supplier',
        ]);

        $movement = InventoryMovement::where('product_id', $this->product->id)->latest('id')->firstOrFail();

        // 2. Individual model instance update -> throws LogicException
        try {
            $movement->update(['notes' => 'Tampered notes']);
            $this->fail('Expected LogicException on individual movement update');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // 3. Individual model instance delete -> throws LogicException
        try {
            $movement->delete();
            $this->fail('Expected LogicException on individual movement delete');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('permanent', $e->getMessage());
        }

        // 4. Eloquent query builder mass update -> throws LogicException via newEloquentBuilder
        try {
            InventoryMovement::where('id', $movement->id)->update(['notes' => 'Bulk tampered']);
            $this->fail('Expected LogicException on Eloquent builder mass update');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('Bulk updating of inventory movements is forbidden', $e->getMessage());
        }

        // 5. Eloquent query builder mass delete -> throws LogicException via newEloquentBuilder
        try {
            InventoryMovement::where('id', $movement->id)->delete();
            $this->fail('Expected LogicException on Eloquent builder mass delete');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('Bulk deletion of inventory movements is forbidden', $e->getMessage());
        }

        // 6. Verify movement record remains completely intact in database
        $this->assertDatabaseHas('inventory_movements', [
            'id' => $movement->id,
            'product_id' => $this->product->id,
            'delta_on_hand' => 2,
        ]);
    }

    public function test_immediate_restock_permits_different_delivery_references_and_null_references(): void
    {
        // 1. First immediate restock with delivery reference A -> succeeds
        $res1 = $this->actingAs($this->owner)->post('/admin/inventory/restock/immediate', [
            'product_id' => $this->product->id,
            'quantity' => 1,
            'supplier_name' => 'Supplier A',
            'delivery_reference' => 'DEL-REF-AAA',
        ]);
        $res1->assertSessionHas('success');

        // 2. Immediate restock with delivery reference B -> succeeds (different reference)
        $res2 = $this->actingAs($this->owner)->post('/admin/inventory/restock/immediate', [
            'product_id' => $this->product->id,
            'quantity' => 1,
            'supplier_name' => 'Supplier B',
            'delivery_reference' => 'DEL-REF-BBB',
        ]);
        $res2->assertSessionHas('success');

        // 3. Immediate restock with NO delivery reference -> succeeds
        $res3 = $this->actingAs($this->owner)->post('/admin/inventory/restock/immediate', [
            'product_id' => $this->product->id,
            'quantity' => 1,
            'supplier_name' => 'Supplier No Ref',
        ]);
        $res3->assertSessionHas('success');

        // 4. Another immediate restock with NO delivery reference -> succeeds (null references are not deduplicated)
        $res4 = $this->actingAs($this->owner)->post('/admin/inventory/restock/immediate', [
            'product_id' => $this->product->id,
            'quantity' => 1,
            'supplier_name' => 'Supplier No Ref 2',
        ]);
        $res4->assertSessionHas('success');
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockAlert;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockIn;
use App\Models\User;
use App\Services\PhysicalInventoryService;
use App\Services\ProductAdministrationService;
use App\Services\StockAlertService;
use App\Services\StockCountService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;
use Tests\TestCase;

class Phase2Step2DomainServicesAndPoliciesTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Category $category;

    protected ProductAdministrationService $productService;
    protected PhysicalInventoryService $inventoryService;
    protected StockCountService $countService;
    protected StockAlertService $alertService;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Business Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales', 'description' => 'Sales Staff']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician', 'description' => 'Technician']);

        $this->owner = User::firstOrCreate(
            ['email' => 'owner.step2@asatechub.test'],
            [
                'name' => 'Alhaji Sani Owner',
                'role_id' => $ownerRole->id,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );
        $this->owner->setRelation('role', $ownerRole);

        $this->sales = User::firstOrCreate(
            ['email' => 'sales.step2@asatechub.test'],
            [
                'name' => 'Musa Sales',
                'role_id' => $salesRole->id,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );
        $this->sales->setRelation('role', $salesRole);

        $this->technician = User::firstOrCreate(
            ['email' => 'tech.step2@asatechub.test'],
            [
                'name' => 'Ibrahim Tech',
                'role_id' => $techRole->id,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );
        $this->technician->setRelation('role', $techRole);

        $this->customer = User::firstOrCreate(
            ['email' => 'customer.step2@asatechub.test'],
            [
                'name' => 'Zainab Customer',
                'role_id' => null,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );

        $this->category = Category::firstOrCreate(
            ['slug' => 'laptops'],
            [
                'name' => 'Laptops',
                'description' => 'Laptops and notebooks',
                'is_active' => true,
                'display_order' => 1,
            ]
        );

        $this->productService = app(ProductAdministrationService::class);
        $this->alertService = app(StockAlertService::class);
        $this->inventoryService = new PhysicalInventoryService($this->alertService);
        $this->countService = new StockCountService($this->alertService);

        LaunchSetting::set('bank_name', 'First Bank of Nigeria', 'bank', 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', 'bank', 'Account Name');
        LaunchSetting::set('account_number', '0123456789', 'bank', 'Account Number');
        LaunchSetting::set('delivery_fee_kaduna_kobo', '550000', 'delivery', 'Delivery Fee Kaduna');
    }

    protected function createProduct(array $overrides = []): Product
    {
        $unique = uniqid();

        $defaults = [
            'category_id' => $this->category->id,
            'name' => 'Test Laptop ' . $unique,
            'slug' => 'test-laptop-' . $unique,
            'brand' => 'HP',
            'model' => 'EliteBook 840 G8',
            'condition' => 'brand_new',
            'spec_summary' => 'Intel Core i5, 16GB RAM, 512GB SSD',
            'specifications' => ['processor' => 'Intel Core i5', 'ram' => '16GB', 'storage' => '512GB SSD'],
            'base_price_kobo' => 45000000,
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ];

        $product = Product::create(array_merge($defaults, $overrides));

        Inventory::firstOrCreate(
            ['product_id' => $product->id],
            [
                'on_hand' => 10,
                'reserved' => 0,
                'low_stock_threshold' => 2,
                'movement_version' => 1,
            ]
        );

        return $product;
    }

    // =========================================================================
    // 1. PRODUCT ADMINISTRATION & PRICING INTEGRITY
    // =========================================================================

    public function test_owner_can_create_draft_with_pricing_and_cost(): void
    {
        $product = $this->productService->createDraft($this->owner, [
            'category_id' => $this->category->id,
            'name' => 'HP ProBook 450 G10',
            'brand' => 'HP',
            'model' => 'ProBook 450 G10',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i7, 16GB RAM, 1TB SSD',
            'base_price_kobo' => 55000000,
            'cost_price_kobo' => 42000000,
            'sku' => 'LAP-HP-450-G10',
        ]);

        $this->assertTrue($product->is_draft);
        $this->assertFalse($product->is_published);
        $this->assertSame(55000000, $product->base_price_kobo);
        $this->assertSame(42000000, $product->cost_price_kobo);
        $this->assertSame('LAP-HP-450-G10', $product->sku);
        $this->assertNotNull($product->inventory);
        $this->assertSame(0, $product->inventory->on_hand);
        $this->assertSame(0, $product->inventory->movement_version);
    }

    public function test_sales_cannot_set_selling_price_on_draft_creation(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('Sales staff cannot set product selling prices');

        $this->productService->createDraft($this->sales, [
            'category_id' => $this->category->id,
            'name' => 'Sales Pricing Attempt Laptop',
            'brand' => 'Dell',
            'model' => 'Latitude 5430',
            'base_price_kobo' => 38000000, // Sales attempting to price
        ]);
    }

    public function test_sales_cannot_modify_selling_price_on_update(): void
    {
        $product = $this->createProduct(['base_price_kobo' => 45000000]);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('Only the Business Owner can modify product selling prices');

        $this->productService->updateProduct($this->sales, $product, [
            'base_price_kobo' => 30000000, // Sales attempted price cut
        ]);
    }

    public function test_sales_cannot_view_or_modify_confidential_cost_price(): void
    {
        $product = $this->createProduct(['cost_price_kobo' => 35000000]);

        // 1. Serialization hides cost price from Sales
        $array = $product->toArray();
        $this->assertArrayNotHasKey('cost_price_kobo', $array);

        // 2. Direct update attempt by Sales is rejected
        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('Confidential cost prices are strictly Owner-only');

        $this->productService->updateProduct($this->sales, $product, [
            'cost_price_kobo' => 20000000,
        ]);
    }

    public function test_technician_is_denied_product_administration(): void
    {
        $product = $this->createProduct();

        $this->expectException(AuthorizationException::class);

        $this->productService->updateProduct($this->technician, $product, [
            'name' => 'Technician Tampered Name',
        ]);
    }

    public function test_publication_checklist_enforcement(): void
    {
        // Incomplete product with zero price
        $draft = $this->productService->createDraft($this->owner, [
            'category_id' => $this->category->id,
            'name' => 'Incomplete Unit',
            'brand' => 'Lenovo',
            'model' => 'V15',
            'condition' => 'brand_new',
            'base_price_kobo' => 0, // Unpriced
            'sku' => 'LAP-LEN-V15',
        ]);

        // 1. Blocked due to unpriced and missing primary image
        try {
            $this->productService->publish($this->owner, $draft);
            $this->fail('Expected ValidationException on unpriced draft publication');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('base_price_kobo', $e->errors());
            $this->assertArrayHasKey('primary_image', $e->errors());
        }

        // 2. Add price, but still missing primary image
        $this->productService->updateProduct($this->owner, $draft, ['base_price_kobo' => 28000000]);
        try {
            $this->productService->publish($this->owner, $draft);
            $this->fail('Expected ValidationException on draft publication without primary image');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('primary_image', $e->errors());
        }

        // 3. Attach primary image with empty alt text -> must be blocked
        $img = \App\Models\ProductImage::create([
            'product_id' => $draft->id,
            'image_path' => 'products/lenovo-v15.webp',
            'alt_text' => '', // Empty alt text
            'display_order' => 1,
            'is_primary' => true,
        ]);
        try {
            $this->productService->publish($this->owner, $draft);
            $this->fail('Expected ValidationException on draft publication with empty image alt text');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('primary_image_alt', $e->errors());
        }

        // 4. Update image with descriptive alt text -> publication succeeds
        $img->update(['alt_text' => 'Lenovo V15 laptop front view with anti-glare display']);
        $published = $this->productService->publish($this->owner, $draft);
        $this->assertTrue($published->is_published);
        $this->assertFalse($published->is_draft);
    }

    public function test_product_duplication_creates_draft_with_clean_inventory(): void
    {
        $source = $this->createProduct([
            'sku' => 'ORIG-SKU-100',
            'cost_price_kobo' => 30000000,
        ]);

        $duplicate = $this->productService->duplicate($this->owner, $source);

        $this->assertNotSame($source->id, $duplicate->id);
        $this->assertStringContainsString('(Copy)', $duplicate->name);
        $this->assertNull($duplicate->sku); // Clean SKU
        $this->assertTrue($duplicate->is_draft);
        $this->assertFalse($duplicate->is_published);
        $this->assertSame(0, $duplicate->inventory->on_hand);
        $this->assertSame(0, $duplicate->inventory->movement_version);
        $this->assertSame(0, InventoryMovement::where('product_id', $duplicate->id)->count());
    }

    public function test_cannot_delete_product_with_order_or_stock_history(): void
    {
        $product = $this->createProduct();

        $order = Order::create([
            'reference' => 'ASH-2026-9999',
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@test.com',
            'customer_phone' => '08012345678',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 45000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 45000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'expires_at' => now()->addDay(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_spec_summary' => 'Core i5 16GB RAM',
            'unit_price_kobo' => 45000000,
            'quantity' => 1,
            'line_total_kobo' => 45000000,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('because customer orders reference it');

        $this->productService->delete($this->owner, $product);
    }

    // =========================================================================
    // 2. PHYSICAL INVENTORY & DUAL-CUSTODY RESTOCK
    // =========================================================================

    public function test_owner_can_receive_immediate_stock(): void
    {
        $product = $this->createProduct();
        $inv = $product->inventory;

        $stockIn = $this->inventoryService->receiveImmediateStock(
            $this->owner,
            $product,
            15,
            32000000,
            'Direct Tech Supplier Ltd',
            'WAYBILL-99001',
            'Immediate store stock delivery'
        );

        $this->assertSame(StockIn::STATUS_APPROVED, $stockIn->status);
        $this->assertSame($this->owner->id, $stockIn->approved_by_staff_id);
        $this->assertSame(25, (int) $inv->fresh()->on_hand); // 10 + 15
        $this->assertSame(2, (int) $inv->fresh()->movement_version);

        $movement = InventoryMovement::where('product_id', $product->id)
            ->where('movement_type', 'physical')
            ->where('reason', 'restock')
            ->first();

        $this->assertNotNull($movement);
        $this->assertSame(2, (int) $movement->inventory_version);
        $this->assertSame(15, (int) $movement->delta_on_hand);
        $this->assertSame(25, (int) $movement->after_on_hand);
        $this->assertSame($stockIn->reference, $movement->reference_id);
    }

    public function test_sales_restock_entry_is_pending_and_does_not_credit_inventory(): void
    {
        $product = $this->createProduct();
        $inv = $product->inventory;

        $stockIn = $this->inventoryService->recordPendingRestock(
            $this->sales,
            $product,
            20,
            'Kaduna Wholesale Parts',
            'WAYBILL-4455',
            'Delivery received by Musa Sales'
        );

        $this->assertSame(StockIn::STATUS_PENDING, $stockIn->status);
        $this->assertNull($stockIn->approved_at);
        $this->assertSame(10, (int) $inv->fresh()->on_hand); // Untouched
        $this->assertSame(1, (int) $inv->fresh()->movement_version); // Untouched
        $this->assertSame(0, InventoryMovement::where('reference_id', $stockIn->reference)->count());
    }

    public function test_sales_cannot_approve_own_or_any_restock(): void
    {
        $product = $this->createProduct();
        $stockIn = $this->inventoryService->recordPendingRestock($this->sales, $product, 10);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('Only the Business Owner can approve restock deliveries');

        $this->inventoryService->approveRestock($this->sales, $stockIn);
    }

    public function test_owner_approves_sales_restock_exactly_once(): void
    {
        $product = $this->createProduct();
        $inv = $product->inventory;
        $stockIn = $this->inventoryService->recordPendingRestock($this->sales, $product, 12);

        $approved = $this->inventoryService->approveRestock($this->owner, $stockIn, 'Verified against delivery docket');

        $this->assertSame(StockIn::STATUS_APPROVED, $approved->status);
        $this->assertSame($this->owner->id, $approved->approved_by_staff_id);
        $this->assertSame(22, (int) $inv->fresh()->on_hand); // 10 + 12
        $this->assertSame(2, (int) $inv->fresh()->movement_version);

        // Idempotency: Attempting to approve again must be rejected
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('because it is in \'approved\' status');

        $this->inventoryService->approveRestock($this->owner, $approved);
    }

    public function test_owner_rejection_of_pending_restock_leaves_stock_untouched(): void
    {
        $product = $this->createProduct();
        $inv = $product->inventory;
        $stockIn = $this->inventoryService->recordPendingRestock($this->sales, $product, 10);

        $rejected = $this->inventoryService->rejectRestock($this->owner, $stockIn, 'Wrong model delivered');

        $this->assertSame(StockIn::STATUS_REJECTED, $rejected->status);
        $this->assertSame(10, (int) $inv->fresh()->on_hand); // Stock remains untouched
        $this->assertSame(1, (int) $inv->fresh()->movement_version);
    }

    public function test_damage_write_off_respects_reservation_invariant(): void
    {
        $product = $this->createProduct();
        $inv = $product->inventory;

        // Reserve 8 units of the 10 on hand
        $inv->update(['reserved' => 8]);

        // Available is 10 - 8 = 2 units.
        // Attempting to write off 3 units must be rejected because it would breach reservations!
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Available stock is 2 (8 units currently reserved for customer orders)');

        $this->inventoryService->recordDamageWriteOff($this->owner, $product, 3, 'Water spill');
    }

    public function test_damage_write_off_succeeds_within_available_stock(): void
    {
        $product = $this->createProduct();
        $inv = $product->inventory;
        $inv->update(['reserved' => 3]); // Available is 7

        $movement = $this->inventoryService->recordDamageWriteOff($this->owner, $product, 2, 'Dropped during display setup');

        $this->assertSame(8, (int) $inv->fresh()->on_hand); // 10 - 2
        $this->assertSame(3, (int) $inv->fresh()->reserved);
        $this->assertSame(2, (int) $inv->fresh()->movement_version);
        $this->assertSame(-2, (int) $movement->delta_on_hand);
        $this->assertSame('damaged', $movement->reason);
    }

    // =========================================================================
    // 3. STOCK-COUNT SERVICE & AUDIT IMMUTABILITY
    // =========================================================================

    public function test_stock_count_draft_capture_and_count_entry(): void
    {
        $product = $this->createProduct();
        $session = $this->countService->createDraftSession($this->sales);

        $item = $this->countService->captureSnapshot($session, $product);
        $this->assertSame(10, $item->snapshot_on_hand);
        $this->assertSame(0, $item->difference);

        // Record physical count: 8 found (2 missing)
        $counted = $this->countService->recordCountedQuantity(
            $session,
            $product,
            8,
            StockCountItem::REASON_DAMAGED_FAULTY,
            'Two units damaged in rear storage'
        );

        $this->assertSame(8, $counted->counted_quantity);
        $this->assertSame(-2, $counted->difference);
    }

    public function test_stock_count_submission_locks_evidence(): void
    {
        $product = $this->createProduct();
        $session = $this->countService->createDraftSession($this->sales);
        $this->countService->captureSnapshot($session, $product);
        $this->countService->recordCountedQuantity($session, $product, 9);

        $submitted = $this->countService->submitForReview($session, $this->sales);
        $this->assertSame(StockCount::STATUS_SUBMITTED, $submitted->status);

        // Evidence is now locked: attempting to record count must fail
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Draft status required');

        $this->countService->recordCountedQuantity($submitted, $product, 10);
    }

    public function test_owner_approval_of_stock_count_posts_reconciliation_movement(): void
    {
        $product = $this->createProduct();
        $inv = $product->inventory;

        $session = $this->countService->createDraftSession($this->sales);
        $this->countService->captureSnapshot($session, $product);
        $this->countService->recordCountedQuantity($session, $product, 7, StockCountItem::REASON_DAMAGED_FAULTY, '3 units missing');
        $submitted = $this->countService->submitForReview($session, $this->sales);

        $approved = $this->countService->approveCount($this->owner, $submitted, 'Audited and approved by owner');

        $this->assertSame(StockCount::STATUS_APPROVED, $approved->status);
        $this->assertSame($this->owner->id, $approved->reviewed_by_staff_id);
        $this->assertSame(7, (int) $inv->fresh()->on_hand); // 10 + (-3) = 7
        $this->assertSame(2, (int) $inv->fresh()->movement_version);

        $movement = InventoryMovement::where('product_id', $product->id)
            ->where('movement_type', 'reconciliation')
            ->where('reason', 'count_adjustment')
            ->first();

        $this->assertNotNull($movement);
        $this->assertSame(-3, (int) $movement->delta_on_hand);
        $this->assertSame(7, (int) $movement->after_on_hand);
        $this->assertSame($approved->count_reference, $movement->reference_id);
    }

    public function test_stock_count_approval_reconciles_against_intervening_restock(): void
    {
        $product = $this->createProduct();
        $inv = $product->inventory;

        // Snapshot captured at on_hand = 10
        $session = $this->countService->createDraftSession($this->sales);
        $this->countService->captureSnapshot($session, $product);

        // Variance: 1 unit extra counted (+1)
        $this->countService->recordCountedQuantity($session, $product, 11, StockCountItem::REASON_DELIVERY_RECEIVED);
        $submitted = $this->countService->submitForReview($session, $this->sales);

        // Intervening restock of +5 units happens before owner reviews count!
        $this->inventoryService->receiveImmediateStock($this->owner, $product, 5);
        $this->assertSame(15, (int) $inv->fresh()->on_hand); // 10 + 5 = 15

        // Owner approves the submitted count!
        // Reconciliation applies variance (+1) to the live balance: 15 + 1 = 16!
        // It does NOT blindly overwrite on_hand with stale counted 11!
        $this->countService->approveCount($this->owner, $submitted);

        $this->assertSame(16, (int) $inv->fresh()->on_hand);
        $this->assertSame(3, (int) $inv->fresh()->movement_version); // Snapshot (1) -> Restock (2) -> Count adj (3)
    }

    public function test_sales_cannot_approve_stock_count(): void
    {
        $product = $this->createProduct();
        $session = $this->countService->createDraftSession($this->sales);
        $this->countService->captureSnapshot($session, $product);
        $submitted = $this->countService->submitForReview($session, $this->sales);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('Only the Business Owner can approve stock count discrepancies');

        $this->countService->approveCount($this->sales, $submitted);
    }

    // =========================================================================
    // 4. LOW-STOCK ALERT LIFECYCLE
    // =========================================================================

    public function test_low_stock_alert_lifecycle_breach_suppression_and_auto_resolution(): void
    {
        $product = $this->createProduct();
        $inv = $product->inventory;
        $inv->update(['on_hand' => 2, 'reserved' => 0, 'low_stock_threshold' => 2]);

        // 1. Threshold breach triggers open alert
        $alert = $this->alertService->evaluateStock($product)->fresh();
        $this->assertNotNull($alert);
        $this->assertSame(StockAlert::STATUS_NEW, $alert->status);
        $this->assertSame('OPEN', $alert->open_lock);

        // 2. Duplicate suppression
        $secondEval = $this->alertService->evaluateStock($product);
        $this->assertSame($alert->id, $secondEval->id);
        $this->assertSame(1, StockAlert::where('alertable_id', $product->id)->open()->count());

        // 3. Acknowledgment
        $acked = $this->alertService->acknowledgeAlert($this->sales, $alert);
        $this->assertSame(StockAlert::STATUS_ACKNOWLEDGED, $acked->status);
        $this->assertSame($this->sales->id, $acked->acknowledged_by_staff_id);
        $this->assertSame('OPEN', $acked->open_lock);

        // 4. Stock replenished above threshold -> Auto-resolves alert
        $inv->update(['on_hand' => 10]);
        $resolved = $this->alertService->resolveAlertIfRestocked($product);
        $this->assertTrue($resolved);

        $freshAlert = $alert->fresh();
        $this->assertSame(StockAlert::STATUS_RESOLVED, $freshAlert->status);
        $this->assertNull($freshAlert->open_lock); // Virtual open lock cleared
        $this->assertNotNull($freshAlert->resolved_at);

        // 5. Subsequent threshold breach opens a fresh alert
        $inv->update(['on_hand' => 1]);
        $newAlert = $this->alertService->evaluateStock($product);
        $this->assertNotNull($newAlert);
        $this->assertNotSame($alert->id, $newAlert->id);
        $this->assertSame(StockAlert::STATUS_NEW, $newAlert->status);
        $this->assertSame(2, StockAlert::where('alertable_id', $product->id)->count());
        $this->assertSame(1, StockAlert::where('alertable_id', $product->id)->open()->count());
    }

    // =========================================================================
    // 5. ATOMIC ROLLBACK & AUDIT DURABILITY
    // =========================================================================

    public function test_physical_restock_rolls_back_atomically_on_error(): void
    {
        $product = $this->createProduct();
        $inv = $product->inventory;

        try {
            DB::transaction(function () use ($product, $inv) {
                $this->inventoryService->receiveImmediateStock($this->owner, $product, 10);
                throw new \RuntimeException('Simulated failure during restock');
            });
        } catch (\RuntimeException $e) {
            // Expected
        }

        // On hand and version remain intact
        $this->assertSame(10, (int) $inv->fresh()->on_hand);
        $this->assertSame(1, (int) $inv->fresh()->movement_version);
        $this->assertSame(0, InventoryMovement::where('product_id', $product->id)->where('reason', 'restock')->count());
        $this->assertSame(0, StockIn::where('product_id', $product->id)->count());
    }

    // =========================================================================
    // 6. CATEGORY VALIDATION & POLICY COVERAGE
    // =========================================================================

    public function test_non_approved_categories_are_strictly_rejected(): void
    {
        $unapprovedCat = Category::create([
            'name' => 'Mobile Phones',
            'slug' => 'phones', // Forbidden category in v1.0 per AGENTS.md §2
            'description' => 'Smartphones and mobile devices',
            'is_active' => true,
            'display_order' => 99,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage("Category 'phones' is not one of the six approved ASATECHUB categories");

        $this->productService->createDraft($this->owner, [
            'category_id' => $unapprovedCat->id,
            'name' => 'Samsung Galaxy S24',
            'brand' => 'Samsung',
            'model' => 'S24',
        ]);
    }

    public function test_laravel_authorization_policies_enforce_exact_role_matrix(): void
    {
        $product = $this->createProduct();
        $inv = $product->inventory;
        $stockIn = $this->inventoryService->recordPendingRestock($this->sales, $product, 5);
        $count = $this->countService->createDraftSession($this->sales);
        $alert = $this->alertService->evaluateStock($product) ?? StockAlert::create([
            'alertable_type' => Product::class,
            'alertable_id' => $product->id,
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 2,
            'metric_at_breach' => 2,
            'status' => StockAlert::STATUS_NEW,
        ]);

        // 1. Owner permissions
        $this->assertTrue($this->owner->can('updatePrice', $product));
        $this->assertTrue($this->owner->can('updateCost', $product));
        $this->assertTrue($this->owner->can('publish', $product));
        $this->assertTrue($this->owner->can('archive', $product));
        $this->assertTrue($this->owner->can('adjust', $inv));
        $this->assertTrue($this->owner->can('approve', $stockIn));
        $this->assertTrue($this->owner->can('approve', $count));

        // 2. Sales permissions
        $this->assertTrue($this->sales->can('view', $product));
        $this->assertTrue($this->sales->can('update', $product));
        $this->assertFalse($this->sales->can('updatePrice', $product));
        $this->assertFalse($this->sales->can('updateCost', $product));
        $this->assertFalse($this->sales->can('publish', $product));
        $this->assertFalse($this->sales->can('archive', $product));
        $this->assertTrue($this->sales->can('view', $inv));
        $this->assertFalse($this->sales->can('adjust', $inv));
        $this->assertTrue($this->sales->can('restock', $inv));
        $this->assertFalse($this->sales->can('approve', $stockIn));
        $this->assertFalse($this->sales->can('approve', $count));
        $this->assertTrue($this->sales->can('acknowledge', $alert));

        // 3. Technician permissions (Strictly assigned jobs only per AGENTS.md §4)
        $this->assertTrue($this->technician->can('view', $product)); // catalog read-only
        $this->assertFalse($this->technician->can('update', $product));
        $this->assertFalse($this->technician->can('updatePrice', $product));
        $this->assertFalse($this->technician->can('updateCost', $product));
        $this->assertFalse($this->technician->can('view', $inv)); // no inventory access
        $this->assertFalse($this->technician->can('adjust', $inv));
        $this->assertFalse($this->technician->can('restock', $inv));
        $this->assertFalse($this->technician->can('view', $stockIn));
        $this->assertFalse($this->technician->can('approve', $stockIn));
        $this->assertFalse($this->technician->can('view', $count));
        $this->assertFalse($this->technician->can('view', $alert));

        // 4. Customer / Guest permissions
        $this->assertFalse($this->customer->can('create', Product::class));
        $this->assertFalse($this->customer->can('view', $inv));
        $this->assertFalse($this->customer->can('view', $stockIn));
        $this->assertFalse($this->customer->can('view', $count));
        $this->assertFalse($this->customer->can('view', $alert));
    }

    public function test_concurrent_independent_connection_double_approval_blocked(): void
    {
        $product = $this->createProduct();
        $stockIn = $this->inventoryService->recordPendingRestock($this->sales, $product, 10);

        // Approve once
        $this->inventoryService->approveRestock($this->owner, $stockIn);

        // Second approval via separate query (simulating concurrent worker/request) must be rejected
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('because it is in \'approved\' status');

        $reloadedStockIn = StockIn::find($stockIn->id);
        $this->inventoryService->approveRestock($this->owner, $reloadedStockIn);
    }

    public function test_all_six_official_categories_are_accepted_and_phones_rejected(): void
    {
        $categories = [
            'laptops' => 'Laptops',
            'desktops' => 'Desktops',
            'projectors' => 'Projectors',
            'printers' => 'Printers',
            'accessories' => 'Accessories',
            'other-ict-equipment' => 'Other ICT Equipment',
        ];

        foreach ($categories as $slug => $name) {
            $cat = Category::firstOrCreate(['slug' => $slug], [
                'name' => $name,
                'description' => "Category for {$name}",
                'display_order' => 1,
                'is_active' => true,
            ]);

            $p = $this->productService->createDraft($this->owner, [
                'category_id' => $cat->id,
                'name' => "Sample {$name} Unit",
                'brand' => 'Brand',
                'model' => 'Model-X',
                'condition' => 'brand_new',
                'sku' => "SKU-CAT-{$slug}",
            ]);

            $this->assertSame($cat->id, $p->category_id);
            $this->assertSame($slug, $p->category->slug);
        }

        // Forbidden categories in v1.0
        foreach (['phones', 'smartphones', 'tablets', 'unapproved-cat'] as $forbiddenSlug) {
            $badCat = Category::firstOrCreate(['slug' => $forbiddenSlug], [
                'name' => ucfirst($forbiddenSlug),
                'description' => 'Disallowed',
                'display_order' => 99,
                'is_active' => true,
            ]);

            try {
                $this->productService->createDraft($this->owner, [
                    'category_id' => $badCat->id,
                    'name' => 'Forbidden Device',
                    'brand' => 'Brand',
                    'model' => 'Model-Y',
                ]);
                $this->fail("Expected ValidationException for category '{$forbiddenSlug}'");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('category_id', $e->errors());
                $this->assertStringContainsString('not one of the six approved', $e->errors()['category_id'][0]);
            }
        }
    }

    public function test_storefront_category_query_with_other_ict_equipment(): void
    {
        $ictCat = Category::firstOrCreate(['slug' => 'other-ict-equipment'], [
            'name' => 'Other ICT Equipment',
            'description' => 'Specialized ICT products',
            'display_order' => 6,
            'is_active' => true,
        ]);

        $product = $this->createProduct([
            'category_id' => $ictCat->id,
            'name' => 'Network Rack Server 42U',
            'slug' => 'network-rack-server-42u',
            'sku' => 'ICT-RCK-42U',
            'is_published' => true,
        ]);

        $response = $this->get('/shop?category=other-ict-equipment');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Storefront/Shop')
            ->where('filters.category', 'other-ict-equipment')
        );
    }

    public function test_legacy_published_products_remain_visible_without_new_checklist_invalidation(): void
    {
        $legacyProduct = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Legacy Phase 1 Laptop',
            'slug' => 'legacy-phase-1-laptop-' . uniqid(),
            'sku' => 'LEGACY-P1-' . uniqid(),
            'brand' => 'Dell',
            'model' => 'Latitude 7420',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i7, 16GB, 512GB',
            'specifications' => [],
            'base_price_kobo' => 60000000,
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);

        Inventory::create([
            'product_id' => $legacyProduct->id,
            'on_hand' => 5,
            'reserved' => 0,
            'low_stock_threshold' => 2,
            'movement_version' => 1,
        ]);

        $this->assertTrue($legacyProduct->is_published);
        $response = $this->get('/shop');
        $response->assertStatus(200);

        $detailResponse = $this->get('/products/' . $legacyProduct->slug);
        $detailResponse->assertStatus(200);
    }

    public function test_publication_blocked_for_archived_product_and_duplicate_sku(): void
    {
        $existing = $this->createProduct(['sku' => 'SKU-EXISTING-99']);

        // 1. Duplicate SKU check
        $draft = $this->productService->createDraft($this->owner, [
            'category_id' => $this->category->id,
            'name' => 'Draft With Duplicate SKU',
            'brand' => 'HP',
            'model' => 'Pavilion',
            'condition' => 'brand_new',
            'base_price_kobo' => 30000000,
            'sku' => 'SKU-UNIQ-TMP',
        ]);

        \App\Models\ProductImage::create([
            'product_id' => $draft->id,
            'image_path' => 'products/hp-pavilion.webp',
            'alt_text' => 'HP Pavilion laptop on desk',
            'display_order' => 1,
            'is_primary' => true,
        ]);

        // 1. Duplicate SKU check via updateProduct
        try {
            $this->productService->updateProduct($this->owner, $draft, ['sku' => 'SKU-EXISTING-99']);
            $this->fail('Expected ValidationException on duplicate SKU');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sku', $e->errors());
            $this->assertStringContainsString('already in use', $e->errors()['sku'][0]);
        }

        // 2. Archived product check
        $draft->update(['is_archived' => true]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Archived product');
        $this->productService->publish($this->owner, $draft);
    }

    public function test_checkout_reservation_triggers_low_stock_alert(): void
    {
        $product = $this->createProduct(['sku' => 'SKU-ALERT-CHK']);
        $inv = $product->inventory;
        $inv->update(['on_hand' => 5, 'reserved' => 0, 'low_stock_threshold' => 2]);

        $this->assertNull(StockAlert::where('alertable_id', $product->id)->open()->first());

        $checkoutService = app(\App\Services\CheckoutService::class);
        $cart = [
            [
                'product_id' => $product->id,
                'name' => $product->name,
                'price_kobo' => $product->base_price_kobo,
                'quantity' => 4,
            ]
        ];

        $checkoutResult = $checkoutService->placeOrder([
            'customer_name' => 'John Doe',
            'customer_email' => 'john.alert@asatechub.test',
            'customer_phone' => '08031234567',
            'fulfilment_type' => 'collection',
            'payment_method' => 'manual_bank_transfer',
            'items' => $cart,
        ]);

        $this->assertInstanceOf(Order::class, $checkoutResult->order);

        /** @var StockAlert $alert */
        $alert = StockAlert::where('alertable_id', $product->id)->open()->first();
        $this->assertNotNull($alert);
        $this->assertSame(StockAlert::STATUS_NEW, $alert->status);
        $this->assertSame(1, (int) $alert->metric_at_breach); // Available = 5 - 4 = 1
        $this->assertSame(2, (int) $alert->threshold);
    }

    public function test_order_expiry_releases_reservation_and_auto_resolves_low_stock_alert(): void
    {
        $product = $this->createProduct(['sku' => 'SKU-ALERT-EXP']);
        $inv = $product->inventory;
        $inv->update(['on_hand' => 5, 'reserved' => 0, 'low_stock_threshold' => 2]);

        $checkoutService = app(\App\Services\CheckoutService::class);
        $cart = [
            [
                'product_id' => $product->id,
                'name' => $product->name,
                'price_kobo' => $product->base_price_kobo,
                'quantity' => 4,
            ]
        ];

        $checkoutResult = $checkoutService->placeOrder([
            'customer_name' => 'Mary Doe',
            'customer_email' => 'mary.expiry@asatechub.test',
            'customer_phone' => '08031234568',
            'fulfilment_type' => 'collection',
            'payment_method' => 'manual_bank_transfer',
            'items' => $cart,
        ]);

        $order = $checkoutResult->order;
        $this->assertNotNull(StockAlert::where('alertable_id', $product->id)->open()->first());

        // Fast-forward order expiry: run OrderExpiryOperation
        $order->update(['expires_at' => now()->subMinutes(10)]);
        $expiryOp = app(\App\Operations\OrderExpiryOperation::class);
        $expiryOp->execute($order, 'Test order expiry release');

        // Available is now 5 (> 2), alert must be resolved!
        $openAlert = StockAlert::where('alertable_id', $product->id)->open()->first();
        $this->assertNull($openAlert);

        $resolvedAlert = StockAlert::where('alertable_id', $product->id)
            ->where('status', StockAlert::STATUS_RESOLVED)
            ->first();
        $this->assertNotNull($resolvedAlert);
        $this->assertNotNull($resolvedAlert->resolved_at);
    }

    public function test_order_cancellation_releases_reservation_and_auto_resolves_low_stock_alert(): void
    {
        $product = $this->createProduct(['sku' => 'SKU-ALERT-CAN']);
        $inv = $product->inventory;
        $inv->update(['on_hand' => 5, 'reserved' => 0, 'low_stock_threshold' => 2]);

        $checkoutService = app(\App\Services\CheckoutService::class);
        $cart = [
            [
                'product_id' => $product->id,
                'name' => $product->name,
                'price_kobo' => $product->base_price_kobo,
                'quantity' => 4,
            ]
        ];

        $checkoutResult = $checkoutService->placeOrder([
            'customer_name' => 'Kabir Doe',
            'customer_email' => 'kabir.cancel@asatechub.test',
            'customer_phone' => '08031234569',
            'fulfilment_type' => 'collection',
            'payment_method' => 'manual_bank_transfer',
            'items' => $cart,
        ]);

        $order = $checkoutResult->order;
        $this->assertNotNull(StockAlert::where('alertable_id', $product->id)->open()->first());

        // Customer cancels while Awaiting Payment
        $cancelOp = app(\App\Operations\OrderCancellationOperation::class);
        $result = $cancelOp->execute($order, 'customer');

        $this->assertSame('cancelled', $result['status']);

        // Available is back to 5 (> 2), alert must be resolved!
        $this->assertNull(StockAlert::where('alertable_id', $product->id)->open()->first());
        $resolvedAlert = StockAlert::where('alertable_id', $product->id)
            ->where('status', StockAlert::STATUS_RESOLVED)
            ->first();
        $this->assertNotNull($resolvedAlert);
    }

    public function test_stock_count_multi_product_atomic_rollback_on_single_product_failure(): void
    {
        $prodA = $this->createProduct(['sku' => 'SKU-MULTI-A']);
        $prodB = $this->createProduct(['sku' => 'SKU-MULTI-B']);

        $invA = $prodA->inventory;
        $invA->update(['on_hand' => 10, 'reserved' => 0, 'movement_version' => 1]);

        $invB = $prodB->inventory;
        $invB->update(['on_hand' => 10, 'reserved' => 8, 'movement_version' => 1]); // 8 reserved!

        $count = $this->countService->createDraftSession($this->sales);
        $this->countService->captureSnapshot($count, $prodA);
        $this->countService->captureSnapshot($count, $prodB);

        // Product A has valid difference: +2 (physical count 12)
        $this->countService->recordCountedQuantity($count, $prodA, 12);

        // Product B has invalid negative difference: count 5 -> new on_hand 5 < reserved 8!
        $this->countService->recordCountedQuantity($count, $prodB, 5);

        $this->countService->submitForReview($count, $this->sales);

        try {
            $this->countService->approveCount($this->owner, $count);
            $this->fail('Expected LogicException on reservation breach for Product B');
        } catch (LogicException $e) {
            $this->assertStringContainsString('would violate active customer reservations', $e->getMessage());
        }

        // Entire transaction rolled back atomically:
        // Product A must NOT have been adjusted!
        $this->assertSame(10, (int) $invA->fresh()->on_hand);
        $this->assertSame(1, (int) $invA->fresh()->movement_version);
        $this->assertSame(0, InventoryMovement::where('product_id', $prodA->id)->where('reason', 'count_adjustment')->count());

        // Product B must NOT have been adjusted!
        $this->assertSame(10, (int) $invB->fresh()->on_hand);
        $this->assertSame(1, (int) $invB->fresh()->movement_version);
        $this->assertSame(0, InventoryMovement::where('product_id', $prodB->id)->where('reason', 'count_adjustment')->count());

        // Count session remains in SUBMITTED status (not approved)
        $this->assertSame(StockCount::STATUS_SUBMITTED, $count->fresh()->status);
    }

    public function test_stock_count_item_immutability_after_submission(): void
    {
        $product = $this->createProduct(['sku' => 'SKU-IMMUT-01']);
        $count = $this->countService->createDraftSession($this->sales);
        $item = $this->countService->captureSnapshot($count, $product);
        $this->countService->recordCountedQuantity($count, $product, 15);

        $this->countService->submitForReview($count, $this->sales);
        $this->assertSame(StockCount::STATUS_SUBMITTED, $count->fresh()->status);

        // 1. Attempting to modify item of submitted session throws LogicException
        try {
            $item->update(['counted_quantity' => 99]);
            $this->fail('Expected LogicException on modifying submitted count item');
        } catch (LogicException $e) {
            $this->assertStringContainsString('Cannot modify count item', $e->getMessage());
        }

        // 2. Attempting to delete item of submitted session throws LogicException
        try {
            $item->delete();
            $this->fail('Expected LogicException on deleting submitted count item');
        } catch (LogicException $e) {
            $this->assertStringContainsString('Cannot delete count item', $e->getMessage());
        }
    }

    public function test_reference_generator_unique_collision_bounded_retry(): void
    {
        $product = $this->createProduct(['sku' => 'SKU-COLLIDE-01']);

        // 1. Create a stock in with fixed reference
        $fixedRef = 'REC-' . date('Y') . '-COLLIDE';
        StockIn::create([
            'reference' => $fixedRef,
            'product_id' => $product->id,
            'quantity_received' => 5,
            'status' => StockIn::STATUS_PENDING,
            'created_by_staff_id' => $this->sales->id,
        ]);

        // Verify ReferenceGenerator detects duplicate error
        try {
            StockIn::create([
                'reference' => $fixedRef,
                'product_id' => $product->id,
                'quantity_received' => 2,
                'status' => StockIn::STATUS_PENDING,
                'created_by_staff_id' => $this->sales->id,
            ]);
            $this->fail('Expected duplicate key QueryException');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertTrue(\App\Support\ReferenceGenerator::isDuplicateReferenceError($e));
        }

        // Verify service generates unique reference cleanly
        $freshStockIn = $this->inventoryService->recordPendingRestock($this->sales, $product, 3);
        $this->assertNotNull($freshStockIn->reference);
        $this->assertNotSame($fixedRef, $freshStockIn->reference);
        $this->assertTrue(\App\Support\ReferenceGenerator::validate($freshStockIn->reference, \App\Support\ReferenceGenerator::PREFIX_STOCK_IN));
    }

    public function test_double_restock_approval_is_blocked_by_pessimistic_lock_and_status_guard(): void
    {
        $product = $this->createProduct(['sku' => 'SKU-GUARD-01']);
        $stockIn = $this->inventoryService->recordPendingRestock($this->sales, $product, 10);
        $inv = $product->inventory;

        // First approval succeeds
        $approved = $this->inventoryService->approveRestock($this->owner, $stockIn);
        $this->assertSame(StockIn::STATUS_APPROVED, $approved->status);
        $this->assertSame(20, (int) $inv->fresh()->on_hand);
        $this->assertSame(2, (int) $inv->fresh()->movement_version);

        // Second approval attempt with the reloaded or fresh model must be rejected immediately
        try {
            $this->inventoryService->approveRestock($this->owner, $stockIn->fresh());
            $this->fail('Expected LogicException on second approval attempt');
        } catch (LogicException $e) {
            $this->assertStringContainsString('approved', $e->getMessage());
        }

        // On hand and movement version MUST NOT be credited twice
        $this->assertSame(20, (int) $inv->fresh()->on_hand);
        $this->assertSame(2, (int) $inv->fresh()->movement_version);
        $this->assertSame(1, InventoryMovement::where('product_id', $product->id)->where('reason', 'restock')->count());
    }
}

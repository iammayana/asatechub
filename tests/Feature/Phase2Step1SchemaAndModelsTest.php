<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\PaymentEvidence;
use App\Models\PaymentVerification;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockIn;
use App\Models\User;
use App\Operations\OrderCancellationOperation;
use App\Operations\OrderExpiryOperation;
use App\Services\CheckoutService;
use App\Support\GuestTokenManager;
use App\Support\Money;
use App\Support\ReferenceGenerator;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LogicException;
use Tests\TestCase;

class Phase2Step1SchemaAndModelsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        // Ensure launch settings for bank & delivery exist for tests
        LaunchSetting::set('bank_name', 'First Bank of Nigeria', 'bank', 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', 'bank', 'Account Name');
        LaunchSetting::set('account_number', '0123456789', 'bank', 'Account Number');
        LaunchSetting::set('delivery_fee_kaduna_kobo', '550000', 'delivery', 'Delivery Fee Kaduna');

        $this->owner = User::firstOrCreate(
            ['email' => 'owner.test@asatechub.test'],
            [
                'name' => 'Test Owner',
                'role' => 'Owner',
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );

        $this->sales = User::firstOrCreate(
            ['email' => 'sales.test@asatechub.test'],
            [
                'name' => 'Test Sales',
                'role' => 'Sales',
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );

        $this->technician = User::firstOrCreate(
            ['email' => 'tech.test@asatechub.test'],
            [
                'name' => 'Test Tech',
                'role' => 'Technician',
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );

        $this->category = Category::firstOrCreate(
            ['slug' => 'laptops'],
            [
                'name' => 'Laptops',
                'description' => 'Test laptops category',
                'is_active' => true,
                'display_order' => 1,
            ]
        );
    }

    protected function createProduct(array $overrides = []): Product
    {
        $unique = uniqid();

        $defaults = [
            'category_id' => $this->category->id,
            'name' => 'Test Product ' . $unique,
            'slug' => 'test-product-' . $unique,
            'brand' => 'HP',
            'model' => 'EliteBook 840',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i5, 8GB RAM, 256GB SSD',
            'specifications' => ['ram' => '8GB', 'storage' => '256GB SSD'],
            'base_price_kobo' => 35000000,
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ];

        return Product::create(array_merge($defaults, $overrides));
    }

    // =========================================================================
    // 1. PRODUCT SCHEMA, BACKFILL, GUARDS & SCOPES
    // =========================================================================

    public function test_legacy_published_products_have_is_draft_false_and_is_archived_false(): void
    {
        $product = $this->createProduct([
            'name' => 'Legacy Core Laptop',
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);

        $fresh = $product->fresh();
        $this->assertFalse($fresh->is_draft);
        $this->assertFalse($fresh->is_archived);
        $this->assertTrue($fresh->is_published);
        $this->assertNull($fresh->sku);
        $this->assertNull($fresh->warranty_note);
        $this->assertNull($fresh->delivery_note);
        $this->assertNull($fresh->bin_location);
    }

    public function test_base_price_kobo_is_preserved_as_canonical_selling_price(): void
    {
        $product = $this->createProduct([
            'name' => 'Pricing Integrity Test Unit',
            'base_price_kobo' => 42000000,
        ]);

        $this->assertSame(42000000, $product->fresh()->base_price_kobo);
        $this->assertSame('₦420,000', $product->fresh()->base_price_money->formatted());
    }

    public function test_product_sku_uniqueness_is_enforced_by_database(): void
    {
        $sku = 'TEST-SKU-' . strtoupper(uniqid());

        $this->createProduct([
            'name' => 'SKU Test Unit 1',
            'sku' => $sku,
        ]);

        $this->expectException(QueryException::class);

        $this->createProduct([
            'name' => 'SKU Test Unit 2 Duplicate',
            'sku' => $sku,
        ]);
    }

    public function test_product_scopes_filter_drafts_and_archived(): void
    {
        $published = $this->createProduct([
            'name' => 'Published Live Unit',
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);

        $draft = $this->createProduct([
            'name' => 'Draft In-Progress Unit',
            'is_published' => false,
            'is_draft' => true,
            'is_archived' => false,
        ]);

        $archived = $this->createProduct([
            'name' => 'Archived Retired Unit',
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => true,
        ]);

        $shopProducts = Product::availableForShop()->pluck('id');
        $this->assertTrue($shopProducts->contains($published->id));
        $this->assertFalse($shopProducts->contains($draft->id));
        $this->assertFalse($shopProducts->contains($archived->id));

        $draftIds = Product::draft()->pluck('id');
        $this->assertTrue($draftIds->contains($draft->id));
        $this->assertFalse($draftIds->contains($published->id));

        $archivedIds = Product::archived()->pluck('id');
        $this->assertTrue($archivedIds->contains($archived->id));
        $this->assertFalse($archivedIds->contains($published->id));
    }

    public function test_cannot_delete_product_with_associated_stock_in_or_stock_count_items(): void
    {
        $product = $this->createProduct([
            'name' => 'Deletable Protected Unit',
        ]);

        StockIn::create([
            'reference' => 'REC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'product_id' => $product->id,
            'quantity_received' => 10,
            'supplier_cost_kobo' => 25000000,
            'supplier_name' => 'Test Supplier Ltd',
            'status' => StockIn::STATUS_PENDING_APPROVAL,
            'created_by_staff_id' => $this->sales->id,
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('because historical stock-in delivery records exist');

        $product->delete();
    }

    // =========================================================================
    // 2. INVENTORY MOVEMENT VERSIONING & IDEMPOTENCY
    // =========================================================================

    public function test_inventory_movement_version_increments_monotonically(): void
    {
        $product = $this->createProduct([
            'name' => 'Version Test Unit',
        ]);

        $inv = Inventory::create([
            'product_id' => $product->id,
            'on_hand' => 20,
            'reserved' => 0,
            'low_stock_threshold' => 3,
            'movement_version' => 1,
        ]);

        $v1 = $inv->advanceVersion();
        $this->assertSame(2, $v1);
        $this->assertSame(2, (int) $inv->fresh()->movement_version);

        $v2 = $inv->advanceVersion();
        $this->assertSame(3, $v2);
        $this->assertSame(3, (int) $inv->fresh()->movement_version);
    }

    public function test_database_enforces_unique_product_inventory_version(): void
    {
        $product = $this->createProduct([
            'name' => 'Uniq Version Test Unit',
        ]);

        InventoryMovement::create([
            'product_id' => $product->id,
            'movement_type' => 'reconciliation',
            'inventory_version' => 1,
            'delta_on_hand' => 5,
            'delta_reserved' => 0,
            'before_on_hand' => 0,
            'after_on_hand' => 5,
            'before_reserved' => 0,
            'after_reserved' => 0,
            'reason' => 'count_adjustment',
            'reference_id' => 'STK-2026-0001',
            'staff_id' => $this->owner->id,
            'notes' => 'First count version 1',
        ]);

        $this->expectException(QueryException::class);

        // Attempt duplicate version 1 for same product
        InventoryMovement::create([
            'product_id' => $product->id,
            'movement_type' => 'reconciliation',
            'inventory_version' => 1,
            'delta_on_hand' => 2,
            'delta_reserved' => 0,
            'before_on_hand' => 5,
            'after_on_hand' => 7,
            'before_reserved' => 0,
            'after_reserved' => 0,
            'reason' => 'count_adjustment',
            'reference_id' => 'STK-2026-0001',
            'staff_id' => $this->owner->id,
            'notes' => 'Duplicate version 1 should fail',
        ]);
    }

    // =========================================================================
    // 3. PHASE 1 RESERVATION WRITERS COMPATIBILITY
    // =========================================================================

    public function test_checkout_service_advances_movement_version_and_assigns_version(): void
    {
        $product = $this->createProduct([
            'name' => 'Checkout Version Test Unit',
        ]);

        $inv = Inventory::create([
            'product_id' => $product->id,
            'on_hand' => 10,
            'reserved' => 0,
            'low_stock_threshold' => 2,
            'movement_version' => 1,
        ]);

        $checkoutService = app(CheckoutService::class);
        $result = $checkoutService->placeOrder([
            'customer_name' => 'Amina Bello',
            'customer_email' => 'amina.bello@example.com',
            'customer_phone' => '08031234567',
            'fulfilment_type' => 'collection',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $order = $result->order;
        $invFresh = $inv->fresh();
        $this->assertSame(2, (int) $invFresh->movement_version);
        $this->assertSame(2, (int) $invFresh->reserved);

        $movement = InventoryMovement::where('product_id', $product->id)
            ->where('movement_type', 'reservation')
            ->where('reason', 'order_reserved')
            ->first();

        $this->assertNotNull($movement);
        $this->assertSame(2, (int) $movement->inventory_version);
        $this->assertSame($order->reference, $movement->reference_id);
    }

    public function test_order_expiry_operation_advances_movement_version_and_assigns_version(): void
    {
        $product = $this->createProduct([
            'name' => 'Expiry Version Test Unit',
        ]);

        $inv = Inventory::create([
            'product_id' => $product->id,
            'on_hand' => 5,
            'reserved' => 0,
            'low_stock_threshold' => 1,
            'movement_version' => 1,
        ]);

        $checkoutService = app(CheckoutService::class);
        $result = $checkoutService->placeOrder([
            'customer_name' => 'Yakubu Danladi',
            'customer_email' => 'yakubu@example.com',
            'customer_phone' => '08022223344',
            'fulfilment_type' => 'collection',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $order = $result->order;

        // Manipulate expires_at to past to trigger expiry
        $order->update(['expires_at' => Carbon::now()->subMinutes(10)]);

        $expired = OrderExpiryOperation::execute($order);
        $this->assertTrue($expired);

        $invFresh = $inv->fresh();
        // Placed order: version was 2. Expiry release: version should be 3.
        $this->assertSame(3, (int) $invFresh->movement_version);
        $this->assertSame(0, (int) $invFresh->reserved);

        $releaseMovement = InventoryMovement::where('product_id', $product->id)
            ->where('movement_type', 'reservation')
            ->where('reason', 'order_expired')
            ->orderBy('id', 'desc')
            ->first();

        $this->assertNotNull($releaseMovement);
        $this->assertSame(3, (int) $releaseMovement->inventory_version);
    }

    public function test_order_cancellation_advances_movement_version_and_assigns_version(): void
    {
        $product = $this->createProduct([
            'name' => 'Cancel Version Test Unit',
        ]);

        $inv = Inventory::create([
            'product_id' => $product->id,
            'on_hand' => 8,
            'reserved' => 0,
            'low_stock_threshold' => 2,
            'movement_version' => 1,
        ]);

        $checkoutService = app(CheckoutService::class);
        $result = $checkoutService->placeOrder([
            'customer_name' => 'Fatima Suleiman',
            'customer_email' => 'fatima@example.com',
            'customer_phone' => '08055556677',
            'fulfilment_type' => 'collection',
            'items' => [
                [
                    'product_id' => $product->id,
                    'quantity' => 2,
                ],
            ],
        ]);

        $order = $result->order;

        $cancellationResult = OrderCancellationOperation::execute($order, 'customer', null, 'Customer opted to change specs');
        $this->assertSame('cancelled', $cancellationResult['status']);

        $invFresh = $inv->fresh();
        // Placed: version 2. Cancelled: version 3.
        $this->assertSame(3, (int) $invFresh->movement_version);
        $this->assertSame(0, (int) $invFresh->reserved);

        $cancelMovement = InventoryMovement::where('product_id', $product->id)
            ->where('movement_type', 'reservation')
            ->where('reason', 'order_cancelled')
            ->orderBy('id', 'desc')
            ->first();

        $this->assertNotNull($cancelMovement);
        $this->assertSame(3, (int) $cancelMovement->inventory_version);
    }

    // =========================================================================
    // 4. LOW-STOCK ALERT VIRTUAL OPEN LOCK & DEDUPLICATION
    // =========================================================================

    public function test_virtual_open_lock_evaluates_correctly_on_alert_states(): void
    {
        $product = $this->createProduct([
            'name' => 'Alert Virtual Column Unit',
        ]);

        $alert = StockAlert::create([
            'alertable_type' => Product::class,
            'alertable_id' => $product->id,
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 2,
            'metric_at_breach' => 1,
            'status' => StockAlert::STATUS_NEW,
        ]);

        $fresh = $alert->fresh();
        $this->assertSame('OPEN', $fresh->open_lock);

        $fresh->update(['status' => StockAlert::STATUS_ACKNOWLEDGED]);
        $this->assertSame('OPEN', $fresh->fresh()->open_lock);

        $fresh->update(['status' => StockAlert::STATUS_RESOLVED]);
        $this->assertNull($fresh->fresh()->open_lock);
    }

    public function test_database_blocks_duplicate_open_stock_alert_for_same_entity(): void
    {
        $product = $this->createProduct([
            'name' => 'Single Open Alert Unit',
        ]);

        StockAlert::create([
            'alertable_type' => Product::class,
            'alertable_id' => $product->id,
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 3,
            'metric_at_breach' => 2,
            'status' => StockAlert::STATUS_NEW,
        ]);

        $this->expectException(QueryException::class);

        // Second open alert for same product must be rejected by unique constraint
        StockAlert::create([
            'alertable_type' => Product::class,
            'alertable_id' => $product->id,
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 3,
            'metric_at_breach' => 1,
            'status' => StockAlert::STATUS_NEW,
        ]);
    }

    public function test_multiple_historical_resolved_alerts_can_coexist_for_same_entity(): void
    {
        $product = $this->createProduct([
            'name' => 'Multi Resolved Alert Unit',
        ]);

        $firstAlert = StockAlert::create([
            'alertable_type' => Product::class,
            'alertable_id' => $product->id,
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 2,
            'metric_at_breach' => 1,
            'status' => StockAlert::STATUS_RESOLVED,
        ]);

        $secondAlert = StockAlert::create([
            'alertable_type' => Product::class,
            'alertable_id' => $product->id,
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 2,
            'metric_at_breach' => 0,
            'status' => StockAlert::STATUS_RESOLVED,
        ]);

        // And a new active open alert can now be created
        $openAlert = StockAlert::create([
            'alertable_type' => Product::class,
            'alertable_id' => $product->id,
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 2,
            'metric_at_breach' => 1,
            'status' => StockAlert::STATUS_NEW,
        ]);

        $this->assertSame(3, StockAlert::where('alertable_id', $product->id)->count());
        $this->assertSame(1, StockAlert::where('alertable_id', $product->id)->open()->count());
        $this->assertSame(2, StockAlert::where('alertable_id', $product->id)->resolved()->count());
    }

    // =========================================================================
    // 5. STOCK COUNT & ITEMS IMMUTABILITY AND GUARDS
    // =========================================================================

    public function test_draft_stock_count_can_be_deleted_but_submitted_or_approved_cannot(): void
    {
        $draftCount = StockCount::create([
            'count_reference' => 'STK-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'status' => StockCount::STATUS_DRAFT,
            'created_by_staff_id' => $this->sales->id,
        ]);

        $this->assertTrue($draftCount->delete());

        $submittedCount = StockCount::create([
            'count_reference' => 'STK-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'status' => StockCount::STATUS_SUBMITTED,
            'created_by_staff_id' => $this->sales->id,
            'submitted_at' => Carbon::now(),
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Submitted and reviewed physical counts are permanent audit evidence.');

        $submittedCount->delete();
    }

    public function test_cannot_update_stock_count_item_when_stock_count_is_approved(): void
    {
        $product = $this->createProduct([
            'name' => 'Count Guard Test Unit',
        ]);

        $approvedCount = StockCount::create([
            'count_reference' => 'STK-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'status' => StockCount::STATUS_APPROVED,
            'created_by_staff_id' => $this->sales->id,
            'submitted_at' => Carbon::now()->subHour(),
            'reviewed_by_staff_id' => $this->owner->id,
            'reviewed_at' => Carbon::now(),
        ]);

        $item = StockCountItem::create([
            'stock_count_id' => $approvedCount->id,
            'product_id' => $product->id,
            'snapshot_on_hand' => 10,
            'snapshot_reserved' => 2,
            'snapshot_version' => 1,
            'snapshot_captured_at' => Carbon::now()->subHour(),
            'counted_quantity' => 9,
            'difference' => -1,
            'reason_code' => StockCountItem::REASON_DAMAGED_FAULTY,
            'notes' => '1 unit damaged in display',
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('is in \'approved\' status');

        $item->update(['counted_quantity' => 10]);
    }

    public function test_database_blocks_duplicate_product_in_same_stock_count_session(): void
    {
        $product = $this->createProduct([
            'name' => 'Session Uniq Count Unit',
        ]);

        $count = StockCount::create([
            'count_reference' => 'STK-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'status' => StockCount::STATUS_DRAFT,
            'created_by_staff_id' => $this->sales->id,
        ]);

        StockCountItem::create([
            'stock_count_id' => $count->id,
            'product_id' => $product->id,
            'snapshot_on_hand' => 15,
            'snapshot_reserved' => 0,
            'snapshot_version' => 1,
            'snapshot_captured_at' => Carbon::now(),
            'counted_quantity' => 15,
            'difference' => 0,
        ]);

        $this->expectException(QueryException::class);

        // Attempting to add the same product to the same count session must fail
        StockCountItem::create([
            'stock_count_id' => $count->id,
            'product_id' => $product->id,
            'snapshot_on_hand' => 15,
            'snapshot_reserved' => 0,
            'snapshot_version' => 1,
            'snapshot_captured_at' => Carbon::now(),
            'counted_quantity' => 14,
            'difference' => -1,
        ]);
    }

    // =========================================================================
    // 6. RESTOCK / STOCK-IN SEPARATION AND PRIVACY
    // =========================================================================

    public function test_sales_stock_in_entry_is_pending_approval_and_does_not_credit_inventory(): void
    {
        $product = $this->createProduct([
            'name' => 'Restock Pending Unit',
        ]);

        $inv = Inventory::create([
            'product_id' => $product->id,
            'on_hand' => 5,
            'reserved' => 0,
            'low_stock_threshold' => 2,
            'movement_version' => 1,
        ]);

        $stockIn = StockIn::create([
            'reference' => 'REC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'product_id' => $product->id,
            'quantity_received' => 20,
            'supplier_cost_kobo' => 14000000,
            'supplier_name' => 'Kaduna Tech Distributors',
            'delivery_reference' => 'WAYBILL-778899',
            'status' => StockIn::STATUS_PENDING_APPROVAL,
            'created_by_staff_id' => $this->sales->id,
        ]);

        $this->assertSame(StockIn::STATUS_PENDING_APPROVAL, $stockIn->fresh()->status);
        // Quantity on hand must remain 5 until Owner approves (Step 2 service)
        $this->assertSame(5, (int) $inv->fresh()->on_hand);
        $this->assertSame(1, (int) $inv->fresh()->movement_version);
    }

    public function test_stock_in_hides_supplier_cost_kobo_in_serialization(): void
    {
        $product = $this->createProduct([
            'name' => 'Restock Serialization Unit',
        ]);

        $stockIn = StockIn::create([
            'reference' => 'REC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'product_id' => $product->id,
            'quantity_received' => 5,
            'supplier_cost_kobo' => 16500000,
            'supplier_name' => 'Lagos Import Co',
            'status' => StockIn::STATUS_PENDING_APPROVAL,
            'created_by_staff_id' => $this->sales->id,
        ]);

        $array = $stockIn->toArray();
        $this->assertArrayNotHasKey('supplier_cost_kobo', $array);

        $json = json_encode($stockIn);
        $this->assertStringNotContainsString('supplier_cost_kobo', $json);
        $this->assertStringNotContainsString('16500000', $json);
    }

    // =========================================================================
    // 7. HARDENING & AUDIT INTEGRITY CHECKS (P0 / P1)
    // =========================================================================

    public function test_inventory_movement_requires_explicit_positive_version(): void
    {
        $product = $this->createProduct([
            'name' => 'Explicit Version Enforcement Unit',
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('InventoryMovement requires an explicit positive inventory_version');

        // Creating without explicit version must NOT be silently auto-allocated
        InventoryMovement::create([
            'product_id' => $product->id,
            'movement_type' => 'physical',
            'delta_on_hand' => 5,
            'delta_reserved' => 0,
            'before_on_hand' => 0,
            'after_on_hand' => 5,
            'before_reserved' => 0,
            'after_reserved' => 0,
            'reason' => 'restock',
            'reference_id' => 'REC-2026-TEST',
            'notes' => 'Test missing version',
        ]);
    }

    public function test_atomic_rollback_of_movement_version_allocation_on_transaction_failure(): void
    {
        $product = $this->createProduct([
            'name' => 'Rollback Version Test Unit',
        ]);

        $inv = Inventory::create([
            'product_id' => $product->id,
            'on_hand' => 10,
            'reserved' => 0,
            'low_stock_threshold' => 2,
            'movement_version' => 1,
        ]);

        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($inv, $product) {
                $lockedInv = Inventory::where('id', $inv->id)->lockForUpdate()->first();
                $lockedInv->movement_version += 1;
                $lockedInv->save();

                InventoryMovement::create([
                    'product_id' => $product->id,
                    'movement_type' => 'reservation',
                    'inventory_version' => $lockedInv->movement_version,
                    'delta_on_hand' => 0,
                    'delta_reserved' => 1,
                    'before_on_hand' => 10,
                    'after_on_hand' => 10,
                    'before_reserved' => 0,
                    'after_reserved' => 1,
                    'reason' => 'order_reserved',
                    'reference_id' => 'ASH-TEST-FAIL',
                    'notes' => 'Will abort',
                ]);

                throw new \RuntimeException('Simulated payment failure inside transaction');
            });
        } catch (\RuntimeException $e) {
            // Expected simulation
        }

        // Must remain at version 1 after rollback
        $this->assertSame(1, (int) $inv->fresh()->movement_version);
        $this->assertSame(0, InventoryMovement::where('product_id', $product->id)->count());
    }

    public function test_stock_count_submission_immutability_and_item_deletion_denial(): void
    {
        $product = $this->createProduct([
            'name' => 'Count Immutability Unit',
        ]);

        $count = StockCount::create([
            'count_reference' => 'STK-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'status' => StockCount::STATUS_DRAFT,
            'created_by_staff_id' => $this->sales->id,
        ]);

        $item = StockCountItem::create([
            'stock_count_id' => $count->id,
            'product_id' => $product->id,
            'snapshot_on_hand' => 10,
            'snapshot_reserved' => 0,
            'snapshot_version' => 1,
            'snapshot_captured_at' => Carbon::now(),
            'counted_quantity' => 10,
            'difference' => 0,
        ]);

        // Transition session to submitted
        $count->update([
            'status' => StockCount::STATUS_SUBMITTED,
            'submitted_at' => Carbon::now(),
        ]);

        // 1. Modifying count item must be blocked
        try {
            $item->update(['counted_quantity' => 12]);
            $this->fail('Expected LogicException on modifying item in submitted session');
        } catch (LogicException $e) {
            $this->assertStringContainsString('is in \'submitted\' status', $e->getMessage());
        }

        // 2. Deleting count item must be blocked
        try {
            $item->delete();
            $this->fail('Expected LogicException on deleting item in submitted session');
        } catch (LogicException $e) {
            $this->assertStringContainsString('is in \'submitted\' status', $e->getMessage());
        }

        // Item still intact
        $this->assertNotNull(StockCountItem::find($item->id));
    }

    public function test_stock_count_review_immutability(): void
    {
        $count = StockCount::create([
            'count_reference' => 'STK-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'status' => StockCount::STATUS_SUBMITTED,
            'created_by_staff_id' => $this->sales->id,
            'submitted_at' => Carbon::now()->subHour(),
        ]);

        // Owner approves
        $count->update([
            'status' => StockCount::STATUS_APPROVED,
            'reviewed_by_staff_id' => $this->owner->id,
            'reviewed_at' => Carbon::now(),
            'review_notes' => 'Approved by owner',
        ]);

        // Attempting to modify reviewed count session must throw
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('because it has already been reviewed (approved)');

        $count->update(['review_notes' => 'Attempted forgery']);
    }

    public function test_reviewed_stock_in_cannot_be_deleted_or_modified(): void
    {
        $product = $this->createProduct([
            'name' => 'Reviewed Stock-In Unit',
        ]);

        $stockIn = StockIn::create([
            'reference' => 'REC-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(3))),
            'product_id' => $product->id,
            'quantity_received' => 10,
            'supplier_cost_kobo' => 20000000,
            'supplier_name' => 'Abuja Tech Warehouse',
            'status' => StockIn::STATUS_PENDING,
            'created_by_staff_id' => $this->sales->id,
        ]);

        // Owner reviews and approves
        $stockIn->update([
            'status' => StockIn::STATUS_APPROVED,
            'approved_by_staff_id' => $this->owner->id,
            'approved_at' => Carbon::now(),
        ]);

        // 1. Cannot delete approved stock-in
        try {
            $stockIn->delete();
            $this->fail('Expected LogicException on deleting approved stock-in');
        } catch (LogicException $e) {
            $this->assertStringContainsString('already been reviewed (approved)', $e->getMessage());
        }

        // 2. Cannot modify approved stock-in
        try {
            $stockIn->update(['quantity_received' => 50]);
            $this->fail('Expected LogicException on modifying approved stock-in');
        } catch (LogicException $e) {
            $this->assertStringContainsString('already been reviewed (approved)', $e->getMessage());
        }

        $this->assertSame(10, $stockIn->fresh()->quantity_received);
    }

    public function test_duplicate_rec_reference_rejected_by_database(): void
    {
        $product = $this->createProduct([
            'name' => 'Uniq Reference Stock-In Unit',
        ]);

        $reference = 'REC-2026-UNIQ1';

        StockIn::create([
            'reference' => $reference,
            'product_id' => $product->id,
            'quantity_received' => 5,
            'supplier_cost_kobo' => 10000000,
            'status' => StockIn::STATUS_PENDING,
            'created_by_staff_id' => $this->sales->id,
        ]);

        $this->expectException(QueryException::class);

        StockIn::create([
            'reference' => $reference,
            'product_id' => $product->id,
            'quantity_received' => 8,
            'supplier_cost_kobo' => 16000000,
            'status' => StockIn::STATUS_PENDING,
            'created_by_staff_id' => $this->sales->id,
        ]);
    }

    public function test_backfill_behavior_for_products_with_zero_one_and_many_movements(): void
    {
        // 1. Product with ZERO movements
        $prodZero = $this->createProduct(['name' => 'Zero Movement Product']);
        $invZero = Inventory::create([
            'product_id' => $prodZero->id,
            'on_hand' => 0,
            'reserved' => 0,
            'low_stock_threshold' => 1,
            'movement_version' => 0,
        ]);

        $nextVerZero = $invZero->advanceVersion();
        $this->assertSame(1, $nextVerZero);
        InventoryMovement::create([
            'product_id' => $prodZero->id,
            'movement_type' => 'physical',
            'inventory_version' => $nextVerZero,
            'delta_on_hand' => 10,
            'delta_reserved' => 0,
            'before_on_hand' => 0,
            'after_on_hand' => 10,
            'before_reserved' => 0,
            'after_reserved' => 0,
            'reason' => 'restock',
            'reference_id' => 'REC-2026-ZERO',
            'notes' => 'First movement for zero-inventory',
        ]);
        $this->assertSame(1, InventoryMovement::where('product_id', $prodZero->id)->count());

        // 2. Product with ONE movement
        $prodOne = $this->createProduct(['name' => 'One Movement Product']);
        $invOne = Inventory::create([
            'product_id' => $prodOne->id,
            'on_hand' => 5,
            'reserved' => 0,
            'low_stock_threshold' => 1,
            'movement_version' => 1,
        ]);
        InventoryMovement::create([
            'product_id' => $prodOne->id,
            'movement_type' => 'physical',
            'inventory_version' => 1,
            'delta_on_hand' => 5,
            'delta_reserved' => 0,
            'before_on_hand' => 0,
            'after_on_hand' => 5,
            'before_reserved' => 0,
            'after_reserved' => 0,
            'reason' => 'restock',
            'reference_id' => 'REC-2026-ONE',
            'notes' => 'Existing legacy movement',
        ]);

        $nextVerOne = $invOne->advanceVersion();
        $this->assertSame(2, $nextVerOne);
        $this->assertGreaterThan(1, $nextVerOne);

        // 3. Product with MULTIPLE movements (4 movements)
        $prodMany = $this->createProduct(['name' => 'Many Movements Product']);
        $invMany = Inventory::create([
            'product_id' => $prodMany->id,
            'on_hand' => 20,
            'reserved' => 0,
            'low_stock_threshold' => 2,
            'movement_version' => 4,
        ]);
        for ($v = 1; $v <= 4; $v++) {
            InventoryMovement::create([
                'product_id' => $prodMany->id,
                'movement_type' => 'physical',
                'inventory_version' => $v,
                'delta_on_hand' => 5,
                'delta_reserved' => 0,
                'before_on_hand' => ($v - 1) * 5,
                'after_on_hand' => $v * 5,
                'before_reserved' => 0,
                'after_reserved' => 0,
                'reason' => 'restock',
                'reference_id' => "REC-2026-MULTI-{$v}",
                'notes' => "Historical movement {$v}",
            ]);
        }

        $nextVerMany = $invMany->advanceVersion();
        $this->assertSame(5, $nextVerMany);
        $this->assertGreaterThan(4, $nextVerMany);
    }
}

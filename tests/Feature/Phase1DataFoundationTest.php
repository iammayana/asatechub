<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\PaymentEvidence;
use App\Models\PaymentVerification;
use App\Models\Product;
use App\Models\User;
use App\Operations\OrderExpiryOperation;
use App\Support\GuestTokenManager;
use App\Support\Money;
use App\Support\ReferenceGenerator;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use LogicException;
use Tests\TestCase;

class Phase1DataFoundationTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_exact_six_category_taxonomy_exists(): void
    {
        $expectedSlugs = [
            'laptops',
            'desktops',
            'projectors',
            'printers',
            'accessories',
            'other-ict-equipment',
        ];

        $categories = Category::all();
        $this->assertCount(6, $categories);

        $this->assertSame(
            $expectedSlugs,
            $categories->sortBy('display_order')->pluck('slug')->values()->all()
        );
    }

    public function test_product_creation_and_cost_price_serialization_protection(): void
    {
        $laptopCategory = Category::where('slug', 'laptops')->firstOrFail();

        $product = Product::create([
            'category_id' => $laptopCategory->id,
            'name' => 'HP ProBook 440 G11',
            'slug' => 'hp-probook-440-g11-test',
            'brand' => 'HP',
            'model' => '440 G11',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i5, 8GB RAM, 512GB SSD',
            'specifications' => [
                'processor' => 'Intel Core i5-1335U',
                'ram' => '8GB DDR4',
                'storage' => '512GB NVMe SSD',
            ],
            'base_price_kobo' => 68500000, // ₦685,000
            'compare_at_price_kobo' => 72000000, // ₦720,000
            'cost_price_kobo' => 58000000, // ₦580,000 (Owner-only)
            'is_published' => true,
            'is_featured' => true,
        ]);

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'slug' => 'hp-probook-440-g11-test',
            'base_price_kobo' => 68500000,
        ]);

        $this->assertSame('₦685,000', $product->base_price_money->formatted());

        // CRITICAL SECURITY TEST: cost_price_kobo must NEVER be in JSON serialization
        $json = $product->toArray();
        $this->assertArrayNotHasKey('cost_price_kobo', $json);
        $this->assertStringNotContainsString('58000000', json_encode($product));
    }

    public function test_inventory_mathematical_invariants_enforced(): void
    {
        $category = Category::where('slug', 'laptops')->firstOrFail();
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Test Laptop',
            'slug' => 'test-laptop',
            'brand' => 'Dell',
            'spec_summary' => '16GB RAM',
            'specifications' => [],
            'base_price_kobo' => 50000000,
            'is_published' => true,
        ]);

        // 1. Valid inventory creation
        $inventory = Inventory::create([
            'product_id' => $product->id,
            'on_hand' => 10,
            'reserved' => 3,
            'low_stock_threshold' => 2,
        ]);

        $this->assertSame(7, $inventory->available);
        $this->assertSame('in_stock', $inventory->stock_badge);

        // 2. Reject negative on_hand
        $this->expectException(InvalidArgumentException::class);
        $inventory->on_hand = -1;
        $inventory->save();
    }

    public function test_inventory_rejects_reserved_exceeding_on_hand(): void
    {
        $category = Category::where('slug', 'laptops')->firstOrFail();
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Test Laptop 2',
            'slug' => 'test-laptop-2',
            'brand' => 'Dell',
            'spec_summary' => '16GB RAM',
            'specifications' => [],
            'base_price_kobo' => 50000000,
            'is_published' => true,
        ]);

        $inventory = Inventory::create([
            'product_id' => $product->id,
            'on_hand' => 5,
            'reserved' => 2,
        ]);

        // Reserved cannot exceed on_hand (available cannot be negative)
        $this->expectException(InvalidArgumentException::class);
        $inventory->reserved = 6;
        $inventory->save();
    }

    public function test_inventory_movements_are_append_only(): void
    {
        $category = Category::where('slug', 'laptops')->firstOrFail();
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Movement Test Laptop',
            'slug' => 'movement-test-laptop',
            'brand' => 'Lenovo',
            'spec_summary' => '8GB RAM',
            'specifications' => [],
            'base_price_kobo' => 45000000,
            'is_published' => true,
        ]);

        $movement = InventoryMovement::create([
            'product_id' => $product->id,
            'movement_type' => 'physical',
            'inventory_version' => 1,
            'delta_on_hand' => 10,
            'delta_reserved' => 0,
            'before_on_hand' => 0,
            'after_on_hand' => 10,
            'before_reserved' => 0,
            'after_reserved' => 0,
            'reason' => 'restock',
            'notes' => 'Initial stock delivery',
        ]);

        $this->assertDatabaseHas('inventory_movements', ['id' => $movement->id]);

        // Attempting to update must throw LogicException
        try {
            $movement->notes = 'Tampered notes';
            $movement->save();
            $this->fail('Expected LogicException when updating inventory movement.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // Attempting to delete must throw LogicException
        try {
            $movement->delete();
            $this->fail('Expected LogicException when deleting inventory movement.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('permanent', $e->getMessage());
        }
    }

    public function test_product_cannot_be_deleted_when_historical_movements_exist(): void
    {
        $category = Category::where('slug', 'laptops')->firstOrFail();
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Protected Laptop',
            'slug' => 'protected-laptop',
            'brand' => 'HP',
            'spec_summary' => '8GB RAM',
            'specifications' => [],
            'base_price_kobo' => 45000000,
            'is_published' => true,
        ]);

        InventoryMovement::create([
            'product_id' => $product->id,
            'movement_type' => 'physical',
            'inventory_version' => 1,
            'delta_on_hand' => 5,
            'delta_reserved' => 0,
            'before_on_hand' => 0,
            'after_on_hand' => 5,
            'before_reserved' => 0,
            'after_reserved' => 0,
            'reason' => 'restock',
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("Cannot delete product '{$product->name}'");
        $product->delete();
    }

    public function test_order_reference_uniqueness_and_generation(): void
    {
        $order1 = Order::create([
            'reference' => 'ASH-2026-0001',
            'customer_name' => 'Amina Bello',
            'customer_email' => 'amina@example.com',
            'customer_phone' => '08012345678',
            'fulfilment_type' => 'delivery',
            'subtotal_kobo' => 68500000,
            'delivery_fee_kobo' => 550000,
            'total_amount_kobo' => 69050000,
            'expires_at' => now()->addHours(24),
        ]);

        $this->assertSame('ASH-2026-0001', $order1->reference);

        // Next generated reference must be ASH-2026-0002
        $nextRef = ReferenceGenerator::generateOrderReference(2026);
        $this->assertSame('ASH-2026-0002', $nextRef);

        // Duplicate reference insertion must throw QueryException
        $this->expectException(QueryException::class);
        Order::create([
            'reference' => 'ASH-2026-0001', // duplicate!
            'customer_name' => 'Second User',
            'customer_email' => 'second@example.com',
            'customer_phone' => '08099999999',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'expires_at' => now()->addHours(24),
        ]);
    }

    public function test_scoped_idempotency_uniqueness(): void
    {
        $idempotencyKey = 'checkout-key-uuid-1234';
        $scope = 'guest-session-5678';

        Order::create([
            'reference' => 'ASH-2026-0010',
            'idempotency_key' => $idempotencyKey,
            'idempotency_scope' => $scope,
            'customer_name' => 'First Order',
            'customer_email' => 'first@example.com',
            'customer_phone' => '08011111111',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 10000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 10000000,
            'expires_at' => now()->addHours(24),
        ]);

        // Duplicate idempotency key within same scope must fail at DB layer
        $this->expectException(QueryException::class);
        Order::create([
            'reference' => 'ASH-2026-0011',
            'idempotency_key' => $idempotencyKey,
            'idempotency_scope' => $scope,
            'customer_name' => 'Duplicate Order',
            'customer_email' => 'duplicate@example.com',
            'customer_phone' => '08022222222',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 10000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 10000000,
            'expires_at' => now()->addHours(24),
        ]);
    }

    public function test_approved_bank_credit_uniqueness_prevents_double_credit(): void
    {
        $owner = User::whereHas('role', fn ($q) => $q->where('name', 'owner'))->firstOrFail();

        $order1 = Order::create([
            'reference' => 'ASH-2026-0020',
            'customer_name' => 'User 1',
            'customer_email' => 'user1@example.com',
            'customer_phone' => '08011111111',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'expires_at' => now()->addHours(24),
        ]);

        $order2 = Order::create([
            'reference' => 'ASH-2026-0021',
            'customer_name' => 'User 2',
            'customer_email' => 'user2@example.com',
            'customer_phone' => '08022222222',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'expires_at' => now()->addHours(24),
        ]);

        $bankCreditId = 'FirstBank:0123456789:NIP-SESSION-99999';

        // Approve Order 1 with this bank credit
        PaymentVerification::create([
            'order_id' => $order1->id,
            'staff_id' => $owner->id,
            'action' => 'approved',
            'receiving_bank_name' => 'FirstBank',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-SESSION-99999',
            'verified_amount_kobo' => 50000000,
            'approved_credit_identifier' => $bankCreditId,
        ]);

        // Attempting to approve Order 2 with the EXACT same bank credit must violate DB unique constraint!
        $this->expectException(QueryException::class);
        PaymentVerification::create([
            'order_id' => $order2->id,
            'staff_id' => $owner->id,
            'action' => 'approved',
            'receiving_bank_name' => 'FirstBank',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-SESSION-99999',
            'verified_amount_kobo' => 50000000,
            'approved_credit_identifier' => $bankCreditId,
        ]);
    }

    public function test_multiple_rejected_verifications_do_not_collide(): void
    {
        $owner = User::whereHas('role', fn ($q) => $q->where('name', 'owner'))->firstOrFail();

        $order = Order::create([
            'reference' => 'ASH-2026-0030',
            'customer_name' => 'User 3',
            'customer_email' => 'user3@example.com',
            'customer_phone' => '08033333333',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'expires_at' => now()->addHours(24),
        ]);

        // Reject 1
        $r1 = PaymentVerification::create([
            'order_id' => $order->id,
            'staff_id' => $owner->id,
            'action' => 'rejected',
            'receiving_bank_name' => 'FirstBank',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => null,
            'verified_amount_kobo' => 0,
            'rejection_reason' => 'transfer_not_found',
            'approved_credit_identifier' => null, // NULL in MySQL unique index allows multiples
        ]);

        // Reject 2 on same order
        $r2 = PaymentVerification::create([
            'order_id' => $order->id,
            'staff_id' => $owner->id,
            'action' => 'rejected',
            'receiving_bank_name' => 'FirstBank',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => null,
            'verified_amount_kobo' => 0,
            'rejection_reason' => 'amount_mismatch',
            'approved_credit_identifier' => null,
        ]);

        $this->assertNotSame($r1->id, $r2->id);
        $this->assertDatabaseCount('payment_verifications', 2);
    }

    public function test_order_items_and_price_snapshots_are_immutable(): void
    {
        $category = Category::where('slug', 'laptops')->firstOrFail();
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Snapshot Laptop',
            'slug' => 'snapshot-laptop',
            'brand' => 'Dell',
            'spec_summary' => '16GB RAM',
            'specifications' => [],
            'base_price_kobo' => 50000000,
            'is_published' => true,
        ]);

        $order = Order::create([
            'reference' => 'ASH-2026-0040',
            'customer_name' => 'Snapshot Customer',
            'customer_email' => 'snap@example.com',
            'customer_phone' => '08044444444',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'expires_at' => now()->addHours(24),
        ]);

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_spec_summary' => $product->spec_summary,
            'unit_price_kobo' => 50000000,
            'quantity' => 1,
            'line_total_kobo' => 50000000,
        ]);

        $this->assertSame('₦500,000', $item->unit_price_money->formatted());

        // Price change on product catalog must not affect order item snapshot
        $product->base_price_kobo = 60000000;
        $product->save();

        $item->refresh();
        $this->assertSame(50000000, $item->unit_price_kobo);

        // Attempting to mutate order item throws LogicException
        $this->expectException(LogicException::class);
        $item->unit_price_kobo = 40000000;
        $item->save();
    }

    public function test_shared_atomic_order_expiry_operation(): void
    {
        $category = Category::where('slug', 'laptops')->firstOrFail();
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Expiring Laptop',
            'slug' => 'expiring-laptop',
            'brand' => 'HP',
            'spec_summary' => '8GB RAM',
            'specifications' => [],
            'base_price_kobo' => 50000000,
            'is_published' => true,
        ]);

        $inv = Inventory::create([
            'product_id' => $product->id,
            'on_hand' => 10,
            'reserved' => 2, // 2 units reserved for this order
        ]);

        $order = Order::create([
            'reference' => 'ASH-2026-0050',
            'customer_name' => 'Expiring Customer',
            'customer_email' => 'expire@example.com',
            'customer_phone' => '08055555555',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 100000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 100000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->subMinute(), // overdue
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_spec_summary' => $product->spec_summary,
            'unit_price_kobo' => 50000000,
            'quantity' => 2,
            'line_total_kobo' => 100000000,
        ]);

        // Execute shared atomic expiry operation
        $executed = OrderExpiryOperation::execute($order);
        $this->assertTrue($executed);

        $order->refresh();
        $inv->refresh();

        $this->assertSame(Order::PAYMENT_EXPIRED, $order->payment_status);
        $this->assertSame(Order::STOCK_RELEASED, $order->stock_reservation_status);
        $this->assertSame(0, $inv->reserved); // Reserved dropped from 2 to 0
        $this->assertSame(10, $inv->available); // Available restored to 10

        // Invariant check: Inventory movement recorded
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'movement_type' => 'reservation',
            'delta_reserved' => -2,
            'reason' => 'order_expired',
        ]);

        // Second call must be idempotent (returns false, does not double-release)
        $secondRun = OrderExpiryOperation::execute($order);
        $this->assertFalse($secondRun);
        $inv->refresh();
        $this->assertSame(0, $inv->reserved);
    }

    public function test_order_serialization_hides_sensitive_fields(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0060',
            'idempotency_key' => 'secret-idempotency-key',
            'idempotency_scope' => 'secret-scope',
            'payload_checksum' => 'secret-checksum',
            'guest_token_hash' => hash('sha256', 'secret-guest-token'),
            'customer_name' => 'Privacy Customer',
            'customer_email' => 'privacy@example.com',
            'customer_phone' => '08066666666',
            'fulfilment_type' => 'delivery',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 550000,
            'total_amount_kobo' => 50550000,
            'internal_notes' => 'Internal sensitive notes for staff only',
            'expires_at' => now()->addHours(24),
        ]);

        $serialized = $order->toArray();
        $this->assertArrayNotHasKey('guest_token_hash', $serialized);
        $this->assertArrayNotHasKey('idempotency_key', $serialized);
        $this->assertArrayNotHasKey('idempotency_scope', $serialized);
        $this->assertArrayNotHasKey('payload_checksum', $serialized);
        $this->assertArrayNotHasKey('internal_notes', $serialized);

        $json = json_encode($order);
        $this->assertStringNotContainsString('secret-guest-token', $json);
        $this->assertStringNotContainsString('Internal sensitive notes', $json);
    }

    public function test_parallel_delay_metadata_preserves_fulfilment_stage(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0070',
            'customer_name' => 'Delay Customer',
            'customer_email' => 'delay@example.com',
            'customer_phone' => '08077777777',
            'fulfilment_type' => 'delivery',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 550000,
            'total_amount_kobo' => 50550000,
            'payment_status' => Order::PAYMENT_PAID,
            'fulfilment_status' => Order::FULFILMENT_SHIPPED, // in-transit
            'expires_at' => now()->addHours(24),
        ]);

        // Record a delay
        $order->is_delayed = true;
        $order->delay_reason = 'vehicle_breakdown';
        $order->delay_new_eta = now()->addDays(1);
        $order->delay_customer_message = 'Delivery van experienced mechanical delay. Delivery rescheduled for tomorrow morning.';
        $order->delayed_at = now();
        $order->save();

        $order->refresh();

        // Structural fulfilment status must NOT be replaced!
        $this->assertSame(Order::FULFILMENT_SHIPPED, $order->fulfilment_status);
        $this->assertTrue($order->is_delayed);
        $this->assertSame('vehicle_breakdown', $order->delay_reason);
        $this->assertNotNull($order->delay_new_eta);
    }

    public function test_cancellation_request_preserves_verification_pending_status(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0080',
            'customer_name' => 'Cancel Request Customer',
            'customer_email' => 'cancelreq@example.com',
            'customer_phone' => '08088888888',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'expires_at' => now()->addHours(24),
        ]);

        $this->assertFalse($order->canBeCancelledDirectlyByClient());
        $this->assertTrue($order->canRequestCancellation());

        // Client submits cancellation request
        $order->cancellation_requested = true;
        $order->cancellation_request_reason = 'Customer ordered wrong laptop model.';
        $order->cancellation_requested_at = now();
        $order->save();

        $order->refresh();

        // Must remain in verification_pending awaiting staff bank review
        $this->assertSame(Order::PAYMENT_VERIFICATION_PENDING, $order->payment_status);
        $this->assertTrue($order->cancellation_requested);
        $this->assertFalse($order->canRequestCancellation());
    }

    public function test_guest_token_rotation_and_revocation(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0090',
            'customer_name' => 'Guest Rotation Customer',
            'customer_email' => 'rotation@example.com',
            'customer_phone' => '08099999999',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'expires_at' => now()->addHours(24),
        ]);

        // Rotate token
        $newToken = GuestTokenManager::rotateToken($order);
        $this->assertSame(64, strlen($newToken));

        $order->refresh();
        $this->assertTrue(GuestTokenManager::verifyToken($newToken, $order->guest_token_hash));

        // Revoke token
        GuestTokenManager::revokeToken($order);
        $order->refresh();
        $this->assertNull($order->guest_token_hash);
        $this->assertFalse(GuestTokenManager::verifyToken($newToken, $order->guest_token_hash));
    }

    public function test_order_cannot_be_deleted(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0099',
            'customer_name' => 'Permanent Customer',
            'customer_email' => 'permanent@example.com',
            'customer_phone' => '08099999990',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'expires_at' => now()->addHours(24),
        ]);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Historical orders are permanent financial records');
        $order->delete();
    }

    public function test_order_expiry_operation_fails_safely_on_insufficient_reserved_balance_without_clamping(): void
    {
        $category = Category::where('slug', 'laptops')->firstOrFail();
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Clamping Guard Laptop',
            'slug' => 'clamping-guard-laptop',
            'brand' => 'HP',
            'spec_summary' => '8GB RAM',
            'specifications' => [],
            'base_price_kobo' => 50000000,
            'is_published' => true,
        ]);

        // Inventory only has 1 reserved unit
        $inv = Inventory::create([
            'product_id' => $product->id,
            'on_hand' => 10,
            'reserved' => 1,
        ]);

        // Order requires releasing 3 units (inconsistent with current inventory reserved balance)
        $order = Order::create([
            'reference' => 'ASH-2026-0098',
            'customer_name' => 'Inconsistent Customer',
            'customer_email' => 'inconsistent@example.com',
            'customer_phone' => '08099999991',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 150000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 150000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->subMinute(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_spec_summary' => $product->spec_summary,
            'unit_price_kobo' => 50000000,
            'quantity' => 3,
            'line_total_kobo' => 150000000,
        ]);

        // Must throw LogicException and NOT silently clamp reserved to 0 or partially apply
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('cannot release 3 reserved units');

        try {
            OrderExpiryOperation::execute($order);
        } finally {
            // Verify that rollback preserved original state
            $order->refresh();
            $inv->refresh();
            $this->assertSame(Order::PAYMENT_AWAITING_PAYMENT, $order->payment_status);
            $this->assertSame(1, $inv->reserved); // Untouched!
        }
    }
}

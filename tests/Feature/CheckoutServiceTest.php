<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\CheckoutService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use InvalidArgumentException;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CheckoutServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected CheckoutService $checkoutService;
    protected Product $product1;
    protected Product $product2;
    protected Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->checkoutService = app(CheckoutService::class);

        // Ensure launch settings for bank & delivery exist for tests
        LaunchSetting::set('bank_name', 'First Bank of Nigeria', 'bank', 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', 'bank', 'Account Name');
        LaunchSetting::set('account_number', '0123456789', 'bank', 'Account Number');
        LaunchSetting::set('delivery_fee_kaduna_kobo', '550000', 'delivery', 'Delivery Fee Kaduna');

        $this->category = Category::where('slug', 'laptops')->firstOrFail();

        $this->product1 = Product::create([
            'category_id' => $this->category->id,
            'name' => 'HP EliteBook 840',
            'slug' => 'hp-elitebook-840',
            'brand' => 'HP',
            'spec_summary' => 'Core i7, 16GB RAM',
            'specifications' => [],
            'base_price_kobo' => 45000000, // ₦450,000
            'is_published' => true,
        ]);

        Inventory::create([
            'product_id' => $this->product1->id,
            'on_hand' => 10,
            'reserved' => 0,
        ]);

        $this->product2 = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Dell Latitude 7420',
            'slug' => 'dell-latitude-7420',
            'brand' => 'Dell',
            'spec_summary' => 'Core i5, 8GB RAM',
            'specifications' => [],
            'base_price_kobo' => 38000000, // ₦380,000
            'is_published' => true,
        ]);

        Inventory::create([
            'product_id' => $this->product2->id,
            'on_hand' => 5,
            'reserved' => 0,
        ]);
    }

    public function test_guest_checkout_creates_order_and_reserves_stock(): void
    {
        $payload = [
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 2],
            ],
            'customer_name' => 'Suleiman Danladi',
            'customer_email' => 'suleiman@example.com',
            'customer_phone' => '08031112222',
            'fulfilment_type' => 'delivery',
            'delivery_address' => '10 Ali Akilu Road, Kaduna',
        ];

        $result = $this->checkoutService->placeOrder($payload);

        $order = $result->order;
        $this->assertInstanceOf(Order::class, $order);
        $this->assertNotNull($result->rawGuestToken);
        $this->assertSame(64, strlen($result->rawGuestToken));
        $this->assertFalse($result->isRetry);

        // Verification of state invariants
        $this->assertSame(Order::PAYMENT_AWAITING_PAYMENT, $order->payment_status);
        $this->assertSame(Order::EVIDENCE_NONE, $order->evidence_review_status);
        $this->assertSame(Order::FULFILMENT_AWAITING_PAYMENT, $order->fulfilment_status);
        $this->assertSame(Order::STOCK_RESERVED, $order->stock_reservation_status);

        // Financial arithmetic verification: (2 * 450,000) + 5,500 delivery = 905,500
        $this->assertSame(90000000, $order->subtotal_kobo);
        $this->assertSame(550000, $order->delivery_fee_kobo);
        $this->assertSame(90550000, $order->total_amount_kobo);

        // Stock hold verification: on_hand = 10, reserved = 2, available = 8
        $inv = $this->product1->fresh()->inventory;
        $this->assertSame(10, $inv->on_hand);
        $this->assertSame(2, $inv->reserved);
        $this->assertSame(8, $inv->available);

        // Movement audit record
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $this->product1->id,
            'movement_type' => 'reservation',
            'delta_reserved' => 2,
            'reference_id' => $order->reference,
        ]);
    }

    public function test_server_authoritative_pricing_ignores_client_tampering(): void
    {
        $payload = [
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 1],
            ],
            'customer_name' => 'Tamperer',
            'customer_email' => 'tamperer@example.com',
            'customer_phone' => '08039998888',
            'fulfilment_type' => 'delivery',
            'subtotal' => 100, // Attempt to pay ₦100 instead of ₦450,000
            'subtotal_kobo' => 100,
            'delivery_fee_kobo' => 0, // Attempt free delivery
            'total_amount_kobo' => 100,
        ];

        $result = $this->checkoutService->placeOrder($payload);
        $order = $result->order;

        // Server must enforce real price: 450,000 + 5,500 = 455,500
        $this->assertSame(45000000, $order->subtotal_kobo);
        $this->assertSame(550000, $order->delivery_fee_kobo);
        $this->assertSame(45550000, $order->total_amount_kobo);
    }

    public function test_consolidates_duplicate_cart_product_lines(): void
    {
        $payload = [
            'items' => [
                ['product_id' => $this->product2->id, 'quantity' => 1],
                ['product_id' => $this->product2->id, 'quantity' => 2],
            ],
            'customer_name' => 'Consolidator',
            'customer_email' => 'consolidator@example.com',
            'customer_phone' => '08037776666',
            'fulfilment_type' => 'collection',
        ];

        $result = $this->checkoutService->placeOrder($payload);
        $order = $result->order;

        // Quantities consolidated: 1 + 2 = 3
        $this->assertSame(38000000 * 3, $order->subtotal_kobo);
        $this->assertSame(0, $order->delivery_fee_kobo);

        $inv = $this->product2->fresh()->inventory;
        $this->assertSame(3, $inv->reserved);
        $this->assertSame(2, $inv->available);
    }

    public function test_blocks_checkout_when_bank_details_are_unconfigured(): void
    {
        // Remove account number
        LaunchSetting::where('key', 'account_number')->delete();

        $payload = [
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 1],
            ],
            'customer_name' => 'Blocked Customer',
            'customer_email' => 'blocked@example.com',
            'customer_phone' => '08035554444',
            'fulfilment_type' => 'collection',
        ];

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('temporarily unavailable');
        $this->checkoutService->placeOrder($payload);
    }

    public function test_blocks_delivery_checkout_when_delivery_fee_is_unconfigured(): void
    {
        LaunchSetting::where('key', 'delivery_fee_kaduna_kobo')->delete();
        LaunchSetting::where('key', 'delivery_fee_kaduna')->delete();

        $payload = [
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 1],
            ],
            'customer_name' => 'Delivery Blocked',
            'customer_email' => 'delblocked@example.com',
            'customer_phone' => '08035554444',
            'fulfilment_type' => 'delivery',
        ];

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Standard delivery is currently unconfigured');
        $this->checkoutService->placeOrder($payload);
    }

    public function test_insufficient_stock_rejects_checkout_without_warehouse_count_leak(): void
    {
        $payload = [
            'items' => [
                ['product_id' => $this->product2->id, 'quantity' => 999], // on_hand is only 5
            ],
            'customer_name' => 'Oversell Customer',
            'customer_email' => 'oversell@example.com',
            'customer_phone' => '08035554444',
            'fulfilment_type' => 'collection',
        ];

        try {
            $this->checkoutService->placeOrder($payload);
            $this->fail('Expected ValidationException for insufficient stock.');
        } catch (ValidationException $e) {
            $message = $e->errors()['cart'][0];
            $this->assertStringContainsString('does not have sufficient stock available', $message);
            // Must NOT leak warehouse on_hand numbers
            $this->assertStringNotContainsString('999', $message);
            $this->assertStringNotContainsString('only 5 available', $message);
        }
    }

    public function test_idempotent_retry_returns_existing_order_without_double_reservation(): void
    {
        $payload = [
            'idempotency_key' => 'idem-checkout-uuid-12345',
            'session_id' => 'session-alpha',
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 1],
            ],
            'customer_name' => 'Idempotent Customer',
            'customer_email' => 'idem@example.com',
            'customer_phone' => '08031112222',
            'fulfilment_type' => 'collection',
        ];

        $result1 = $this->checkoutService->placeOrder($payload);
        $this->assertFalse($result1->isRetry);

        $invBefore = $this->product1->fresh()->inventory->reserved;
        $this->assertSame(1, $invBefore);

        // Immediate retry with identical payload
        $result2 = $this->checkoutService->placeOrder($payload);
        $this->assertTrue($result2->isRetry);
        $this->assertSame($result1->order->id, $result2->order->id);
        $this->assertSame($result1->order->reference, $result2->order->reference);

        // Reserved stock MUST NOT be incremented again!
        $invAfter = $this->product1->fresh()->inventory->reserved;
        $this->assertSame(1, $invAfter);
    }

    public function test_idempotent_key_reuse_with_mismatched_payload_is_rejected(): void
    {
        $payload1 = [
            'idempotency_key' => 'idem-conflict-key',
            'session_id' => 'session-beta',
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 1],
            ],
            'customer_name' => 'Customer A',
            'customer_email' => 'custA@example.com',
            'customer_phone' => '08031112222',
            'fulfilment_type' => 'collection',
        ];

        $this->checkoutService->placeOrder($payload1);

        $payload2 = [
            'idempotency_key' => 'idem-conflict-key', // Reused key
            'session_id' => 'session-beta',
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 2], // Mismatched quantity!
            ],
            'customer_name' => 'Customer A',
            'customer_email' => 'custA@example.com',
            'customer_phone' => '08031112222',
            'fulfilment_type' => 'collection',
        ];

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('previously used with a different request payload');
        $this->checkoutService->placeOrder($payload2);
    }

    public function test_idempotent_key_with_different_guest_sessions_do_not_collide(): void
    {
        $payloadGuest1 = [
            'idempotency_key' => 'shared-client-key-999',
            'session_id' => 'guest-session-alpha',
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 1],
            ],
            'customer_name' => 'Guest Alpha',
            'customer_email' => 'alpha@example.com',
            'customer_phone' => '08031112222',
            'fulfilment_type' => 'collection',
        ];

        $payloadGuest2 = [
            'idempotency_key' => 'shared-client-key-999',
            'session_id' => 'guest-session-beta', // Different session scope!
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 1],
            ],
            'customer_name' => 'Guest Beta',
            'customer_email' => 'beta@example.com',
            'customer_phone' => '08032223333',
            'fulfilment_type' => 'collection',
        ];

        $result1 = $this->checkoutService->placeOrder($payloadGuest1);
        $result2 = $this->checkoutService->placeOrder($payloadGuest2);

        $this->assertFalse($result1->isRetry);
        $this->assertFalse($result2->isRetry);
        $this->assertNotSame($result1->order->id, $result2->order->id);
        $this->assertNotSame($result1->order->reference, $result2->order->reference);
    }

    public function test_idempotent_key_detects_changed_delivery_address(): void
    {
        $payload1 = [
            'idempotency_key' => 'address-test-key-555',
            'session_id' => 'session-addr-check',
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 1],
            ],
            'customer_name' => 'Address Checker',
            'customer_email' => 'addr@example.com',
            'customer_phone' => '08031112222',
            'fulfilment_type' => 'delivery',
            'delivery_address' => '10 Ali Akilu Road, Kaduna',
        ];

        $this->checkoutService->placeOrder($payload1);

        $payload2 = $payload1;
        $payload2['delivery_address'] = '20 Muhammadu Buhari Way, Kaduna'; // Changed address!

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('previously used with a different request payload');
        $this->checkoutService->placeOrder($payload2);
    }

    public function test_checkout_failure_rollback_leaves_no_orphaned_reservation_and_subsequent_request_succeeds(): void
    {
        $invBefore = $this->product1->fresh()->inventory->reserved;

        // Attempt checkout with unconfigured delivery fee to force failure
        LaunchSetting::set('delivery_fee_kaduna_kobo', null, 'delivery', 'Delivery Fee Kaduna');
        LaunchSetting::set('delivery_fee_kaduna', null, 'delivery', 'Delivery Fee Kaduna');

        try {
            $this->checkoutService->placeOrder([
                'items' => [
                    ['product_id' => $this->product1->id, 'quantity' => 2],
                ],
                'customer_name' => 'Rollback Tester',
                'customer_email' => 'rollback@example.com',
                'customer_phone' => '08031112222',
                'fulfilment_type' => 'delivery',
            ]);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            // Expected failure
        }

        // Verify reserved stock was not retained
        $invAfter = $this->product1->fresh()->inventory->reserved;
        $this->assertSame($invBefore, $invAfter);

        // Reconfigure delivery fee and verify clean subsequent request succeeds
        LaunchSetting::set('delivery_fee_kaduna_kobo', '550000', 'delivery', 'Delivery Fee Kaduna');

        $result = $this->checkoutService->placeOrder([
            'items' => [
                ['product_id' => $this->product1->id, 'quantity' => 2],
            ],
            'customer_name' => 'Rollback Tester',
            'customer_email' => 'rollback@example.com',
            'customer_phone' => '08031112222',
            'fulfilment_type' => 'delivery',
        ]);

        $this->assertInstanceOf(Order::class, $result->order);
        $this->assertSame($invBefore + 2, $this->product1->fresh()->inventory->reserved);
    }
}

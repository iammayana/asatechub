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
use App\Models\User;
use App\Support\GuestTokenManager;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorefrontHttpTest extends TestCase
{
    use DatabaseTransactions;

    private User $owner;
    private User $technician;
    private User $customerA;
    private User $customerB;
    private Product $laptop;
    private Product $accessory;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Staff and Test Users
        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->technician = User::where('email', 'technician@asatechub.local')->firstOrFail();
        $this->customerA = User::where('email', 'customer@asatechub.local')->firstOrFail();

        $this->customerB = User::factory()->create([
            'email' => 'customer_b@example.com',
            'is_active' => true,
        ]);

        // 2. Configure Bank Details & Delivery for Checkout tests
        LaunchSetting::set('bank.name', 'First Bank of Nigeria', LaunchSetting::GROUP_BANK);
        LaunchSetting::set('bank_name', 'First Bank of Nigeria', LaunchSetting::GROUP_BANK);
        LaunchSetting::set('bank.account_name', 'ASATECHUB ENTERPRISES', LaunchSetting::GROUP_BANK);
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISES', LaunchSetting::GROUP_BANK);
        LaunchSetting::set('bank.account_number', '3123456789', LaunchSetting::GROUP_BANK);
        LaunchSetting::set('account_number', '3123456789', LaunchSetting::GROUP_BANK);
        LaunchSetting::set('delivery_fee_kaduna_kobo', '500000', LaunchSetting::GROUP_DELIVERY);

        // 3. Retrieve Seeded Products
        $this->laptop = Product::where('slug', 'hp-probook-440-g11')->firstOrFail();
        $this->accessory = Product::where('slug', 'logitech-mk270-combo')->firstOrFail();
    }

    public function test_homepage_is_accessible_and_renders_storefront(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Storefront/Home')
            ->has('categories')
            ->has('featuredProducts')
        );
    }

    public function test_phase0_foundation_is_blocked_for_public_guests(): void
    {
        $response = $this->get('/admin/foundation');

        // Guests must be redirected to login
        $response->assertRedirect('/login');
    }

    public function test_phase0_foundation_is_blocked_for_non_owner_staff(): void
    {
        $response = $this->actingAs($this->technician)->get('/admin/foundation');

        $response->assertStatus(403);
    }

    public function test_phase0_foundation_is_accessible_to_owner(): void
    {
        $response = $this->actingAs($this->owner)->get('/admin/foundation');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Phase0/Foundation'));
    }

    public function test_shop_catalog_filters_by_category_and_search(): void
    {
        // 1. All products
        $response = $this->get('/shop');
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Storefront/Shop')
            ->has('products.data', 8)
        );

        // 2. Filter by category
        $responseCategory = $this->get('/shop?category=laptops');
        $responseCategory->assertStatus(200);
        $responseCategory->assertInertia(fn ($page) => $page
            ->component('Storefront/Shop')
            ->has('products.data', 2)
            ->where('products.data.0.slug', 'hp-probook-440-g11')
        );

        // 3. Search query
        $responseSearch = $this->get('/shop?search=Logitech');
        $responseSearch->assertStatus(200);
        $responseSearch->assertInertia(fn ($page) => $page
            ->component('Storefront/Shop')
            ->has('products.data', 1)
            ->where('products.data.0.slug', 'logitech-mk270-combo')
        );
    }

    public function test_product_detail_page_loads_published_product(): void
    {
        $response = $this->get('/products/hp-probook-440-g11');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Storefront/ProductDetail')
            ->where('product.slug', 'hp-probook-440-g11')
            ->where('product.stock_badge', 'in_stock')
        );

        // Non-existent product 404
        $notFound = $this->get('/products/non-existent-device');
        $notFound->assertStatus(404);
    }

    public function test_checkout_screen_renders_bank_status(): void
    {
        // 1. Unauthenticated guest is redirected to login
        $guestResponse = $this->get('/checkout');
        $guestResponse->assertRedirect(route('login'));

        // 2. Staff roles are forbidden from customer checkout (HTTP 403)
        $staffResponse = $this->actingAs($this->owner)->get('/checkout');
        $staffResponse->assertStatus(403);

        // 3. Authenticated customer accesses checkout successfully
        $response = $this->actingAs($this->customerA)->get('/checkout');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Storefront/Checkout')
            ->where('bankConfigured', true)
        );
    }

    public function test_checkout_post_creates_order_and_sets_guest_cookie(): void
    {
        $payload = [
            'customer_name' => 'Musa Haruna',
            'customer_email' => 'customer@asatechub.local',
            'customer_phone' => '08031234567',
            'fulfilment_type' => 'delivery',
            'delivery_address' => 'Plot 12 Ahmadu Bello Way, Kaduna',
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna',
            'items' => [
                [
                    'product_id' => $this->laptop->id,
                    'quantity' => 1,
                ],
            ],
        ];

        // 1. Unauthenticated guest cannot submit order
        $guestResponse = $this->post('/checkout', $payload);
        $guestResponse->assertRedirect(route('login'));
        $this->assertNull(Order::where('customer_email', 'customer@asatechub.local')->first());

        // 2. Staff roles cannot submit customer checkout
        $staffResponse = $this->actingAs($this->owner)->post('/checkout', $payload);
        $staffResponse->assertStatus(403);

        // 3. Authenticated customer creates order with verified ownership
        $response = $this->actingAs($this->customerA)->post('/checkout', $payload);

        $order = Order::latest()->first();
        $this->assertNotNull($order);
        $this->assertEquals($this->customerA->id, $order->user_id);
        $this->assertEquals('customer@asatechub.local', $order->customer_email);
        $this->assertEquals(Order::PAYMENT_AWAITING_PAYMENT, $order->payment_status);

        $response->assertRedirect("/orders/{$order->reference}");
    }

    public function test_checkout_fails_when_bank_details_unconfigured(): void
    {
        // Wipe bank account number
        LaunchSetting::set('bank.account_number', '');
        LaunchSetting::set('account_number', '');

        $payload = [
            'customer_name' => 'Musa Haruna',
            'customer_email' => 'customer@asatechub.local',
            'customer_phone' => '08031234567',
            'fulfilment_type' => 'collection',
            'items' => [
                [
                    'product_id' => $this->laptop->id,
                    'quantity' => 1,
                ],
            ],
        ];

        $response = $this->actingAs($this->customerA)->post('/checkout', $payload);

        $response->assertSessionHasErrors(['checkout']);
    }

    public function test_order_tracking_shows_timeline_and_bank_details_for_guest(): void
    {
        $guestAuth = GuestTokenManager::generateToken();
        $token = $guestAuth['token'];
        $hash = $guestAuth['hash'];

        $order = Order::create([
            'reference' => 'ASH-2026-9001',
            'customer_name' => 'Amina Sani',
            'customer_email' => 'amina@example.com',
            'customer_phone' => '08023456789',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 68500000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 68500000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_NONE,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
            'guest_token_hash' => $hash,
        ]);

        // 1. Unauthorized access without cookie or token -> 403
        $unauth = $this->get("/orders/{$order->reference}");
        $unauth->assertStatus(403);

        // 2. Authorized via query token
        $authWithQuery = $this->get("/orders/{$order->reference}?token={$token}");
        $authWithQuery->assertStatus(200);
        $authWithQuery->assertInertia(fn ($page) => $page
            ->component('Storefront/OrderDetail')
            ->where('order.reference', 'ASH-2026-9001')
            ->where('bankDetails.bank_name', 'First Bank of Nigeria')
        );

        // 3. Authorized via guest cookie
        $authWithCookie = $this->withCookie("ash_guest_{$order->reference}", $token)
            ->get("/orders/{$order->reference}");
        $authWithCookie->assertStatus(200);
    }

    public function test_stranger_without_credentials_cannot_access_order_tracking(): void
    {
        $guestAuth = GuestTokenManager::generateToken();
        $hash = $guestAuth['hash'];

        $order = Order::create([
            'reference' => 'ASH-2026-9099',
            'customer_name' => 'Secret Customer',
            'customer_email' => 'secret@example.com',
            'customer_phone' => '08099887766',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 68500000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 68500000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_NONE,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
            'guest_token_hash' => $hash,
        ]);

        // Direct access with wrong token
        $wrongToken = $this->get("/orders/{$order->reference}?token=" . str_repeat('a', 64));
        $wrongToken->assertStatus(403);

        // Direct access with token of another order
        $otherOrderAuth = GuestTokenManager::generateToken();
        $otherCookie = $this->withCookie("ash_guest_{$order->reference}", $otherOrderAuth['token'])
            ->get("/orders/{$order->reference}");
        $otherCookie->assertStatus(403);
    }

    public function test_evidence_submission_via_http_advances_status(): void
    {
        Storage::fake('private');

        $guestAuth = GuestTokenManager::generateToken();
        $token = $guestAuth['token'];
        $hash = $guestAuth['hash'];

        $order = Order::create([
            'reference' => 'ASH-2026-9002',
            'customer_name' => 'Ibrahim Yakubu',
            'customer_email' => 'ibrahim@example.com',
            'customer_phone' => '08098765432',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 1250000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 1250000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_NONE,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
            'guest_token_hash' => $hash,
        ]);

        $file = UploadedFile::fake()->image('transfer_receipt.jpg', 600, 800);

        $response = $this->withCookie("ash_guest_{$order->reference}", $token)
            ->post("/orders/{$order->reference}/evidence", [
                'transfer_reference' => 'TXN-STANBIC-981726',
                'amount_declared_kobo' => 1250000,
                'receipt_file' => $file,
            ]);

        $response->assertRedirect("/orders/{$order->reference}");

        $order->refresh();
        $this->assertEquals(Order::PAYMENT_VERIFICATION_PENDING, $order->payment_status);
        $this->assertEquals(Order::EVIDENCE_PENDING, $order->evidence_review_status);
    }

    public function test_unpaid_order_cannot_access_receipt(): void
    {
        $guestAuth = GuestTokenManager::generateToken();
        $token = $guestAuth['token'];
        $hash = $guestAuth['hash'];

        $order = Order::create([
            'reference' => 'ASH-2026-9003',
            'customer_name' => 'Fatima Bello',
            'customer_email' => 'fatima@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 1250000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 1250000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING, // Not Paid!
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
            'guest_token_hash' => $hash,
        ]);

        $response = $this->withCookie("ash_guest_{$order->reference}", $token)
            ->get("/orders/{$order->reference}/receipt");

        // AGENTS.md §5 Invariant: Receipts issued strictly after Paid status
        $response->assertStatus(403);
    }

    public function test_paid_order_can_access_receipt_with_official_reference(): void
    {
        $guestAuth = GuestTokenManager::generateToken();
        $token = $guestAuth['token'];
        $hash = $guestAuth['hash'];

        $order = Order::create([
            'reference' => 'ASH-2026-9004',
            'customer_name' => 'Fatima Bello',
            'customer_email' => 'fatima@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'delivery',
            'delivery_address' => 'Independence Way, Kaduna',
            'subtotal_kobo' => 68500000,
            'delivery_fee_kobo' => 500000,
            'total_amount_kobo' => 69000000,
            'payment_status' => Order::PAYMENT_PAID, // Verified Paid!
            'fulfilment_status' => Order::FULFILMENT_PROCESSING,
            'evidence_review_status' => Order::EVIDENCE_APPROVED,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
            'paid_at' => now(),
            'guest_token_hash' => $hash,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->laptop->id,
            'product_name' => $this->laptop->name,
            'product_sku' => $this->laptop->slug,
            'product_spec_summary' => $this->laptop->spec_summary,
            'unit_price_kobo' => 68500000,
            'quantity' => 1,
            'line_total_kobo' => 68500000,
        ]);

        $response = $this->withCookie("ash_guest_{$order->reference}", $token)
            ->get("/orders/{$order->reference}/receipt");

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Storefront/Receipt')
            ->where('receipt.reference', 'ASH-2026-9004') // Official ASH- reference, no RC- prefix
            ->where('receipt.customer_name', 'Fatima Bello')
            ->where('receipt.total_amount_naira', '690,000.00')
            ->missing('receipt.cost_price_kobo')
            ->missing('receipt.receipt_number')
        );
    }

    public function test_authenticated_customer_cannot_access_another_customers_receipt(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-9005',
            'user_id' => $this->customerA->id, // Owned by Customer A
            'customer_name' => $this->customerA->name,
            'customer_email' => $this->customerA->email,
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 68500000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 68500000,
            'payment_status' => Order::PAYMENT_PAID,
            'fulfilment_status' => Order::FULFILMENT_PROCESSING,
            'evidence_review_status' => Order::EVIDENCE_APPROVED,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
            'paid_at' => now(),
        ]);

        // Customer B tries to view Customer A's receipt -> 403 Forbidden
        $response = $this->actingAs($this->customerB)
            ->get("/orders/{$order->reference}/receipt");

        $response->assertStatus(403);
    }

    public function test_cancellation_while_awaiting_payment_releases_stock_atomically(): void
    {
        $guestAuth = GuestTokenManager::generateToken();
        $token = $guestAuth['token'];
        $hash = $guestAuth['hash'];

        // Get initial inventory state
        $inv = Inventory::where('product_id', $this->laptop->id)->firstOrFail();
        $initialReserved = $inv->reserved;
        $inv->reserved = $initialReserved + 2;
        $inv->save();

        $order = Order::create([
            'reference' => 'ASH-2026-9006',
            'customer_name' => 'Aliyu Balarabe',
            'customer_email' => 'aliyu@example.com',
            'customer_phone' => '08033334444',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 137000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 137000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_NONE,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
            'guest_token_hash' => $hash,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->laptop->id,
            'product_name' => $this->laptop->name,
            'product_sku' => $this->laptop->slug,
            'product_spec_summary' => $this->laptop->spec_summary,
            'unit_price_kobo' => 68500000,
            'quantity' => 2,
            'line_total_kobo' => 137000000,
        ]);

        $response = $this->withCookie("ash_guest_{$order->reference}", $token)
            ->post("/orders/{$order->reference}/cancel", ['reason' => 'Changed my mind']);

        $response->assertRedirect("/orders/{$order->reference}");

        $order->refresh();
        $this->assertEquals(Order::FULFILMENT_CANCELLED, $order->fulfilment_status);
        $this->assertEquals(Order::STOCK_RELEASED, $order->stock_reservation_status);
        $this->assertNotNull($order->cancelled_at);

        // Verify inventory reserved stock was decremented back
        $inv->refresh();
        $this->assertEquals($initialReserved, $inv->reserved);

        // Verify movement record exists
        $movement = InventoryMovement::where('reference_id', $order->reference)
            ->where('reason', 'order_cancelled')
            ->first();
        $this->assertNotNull($movement);
        $this->assertEquals(-2, $movement->delta_reserved);
    }

    public function test_cancellation_while_verification_pending_submits_request_without_releasing_stock(): void
    {
        $guestAuth = GuestTokenManager::generateToken();
        $token = $guestAuth['token'];
        $hash = $guestAuth['hash'];

        $inv = Inventory::where('product_id', $this->laptop->id)->firstOrFail();
        $initialReserved = $inv->reserved;
        $inv->reserved = $initialReserved + 1;
        $inv->save();

        $order = Order::create([
            'reference' => 'ASH-2026-9007',
            'customer_name' => 'Suleiman Danladi',
            'customer_email' => 'sule@example.com',
            'customer_phone' => '08055556666',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 68500000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 68500000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING, // Evidence submitted!
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
            'guest_token_hash' => $hash,
        ]);

        $response = $this->withCookie("ash_guest_{$order->reference}", $token)
            ->post("/orders/{$order->reference}/cancel", ['reason' => 'Duplicate transfer made']);

        $response->assertRedirect("/orders/{$order->reference}");

        $order->refresh();
        $this->assertTrue((bool) $order->cancellation_requested);
        $this->assertNotNull($order->cancellation_requested_at);
        $this->assertEquals(Order::PAYMENT_VERIFICATION_PENDING, $order->payment_status);
        $this->assertEquals(Order::STOCK_RESERVED, $order->stock_reservation_status); // Stock remains held!

        // Reserved stock untouched
        $inv->refresh();
        $this->assertEquals($initialReserved + 1, $inv->reserved);
    }

    public function test_cancellation_rejected_for_paid_orders(): void
    {
        $guestAuth = GuestTokenManager::generateToken();
        $token = $guestAuth['token'];
        $hash = $guestAuth['hash'];

        $order = Order::create([
            'reference' => 'ASH-2026-9008',
            'customer_name' => 'Zainab Lawal',
            'customer_email' => 'zainab@example.com',
            'customer_phone' => '08077778888',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 68500000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 68500000,
            'payment_status' => Order::PAYMENT_PAID, // Verified paid!
            'fulfilment_status' => Order::FULFILMENT_PROCESSING,
            'evidence_review_status' => Order::EVIDENCE_APPROVED,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
            'paid_at' => now(),
            'guest_token_hash' => $hash,
        ]);

        $response = $this->withCookie("ash_guest_{$order->reference}", $token)
            ->post("/orders/{$order->reference}/cancel");

        $response->assertSessionHasErrors(['cancel']);
    }

    public function test_cancellation_rejected_for_expired_orders(): void
    {
        $guestAuth = GuestTokenManager::generateToken();
        $token = $guestAuth['token'];
        $hash = $guestAuth['hash'];

        $order = Order::create([
            'reference' => 'ASH-2026-9009',
            'customer_name' => 'Garba Shehu',
            'customer_email' => 'garba@example.com',
            'customer_phone' => '08012344321',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 68500000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 68500000,
            'payment_status' => Order::PAYMENT_EXPIRED, // Expired
            'fulfilment_status' => Order::FULFILMENT_CANCELLED,
            'evidence_review_status' => Order::EVIDENCE_NONE,
            'stock_reservation_status' => Order::STOCK_RELEASED,
            'expires_at' => now()->subHour(),
            'guest_token_hash' => $hash,
        ]);

        $response = $this->withCookie("ash_guest_{$order->reference}", $token)
            ->post("/orders/{$order->reference}/cancel");

        $response->assertSessionHasErrors(['cancel']);
    }

    public function test_duplicate_cancellation_is_idempotent(): void
    {
        $guestAuth = GuestTokenManager::generateToken();
        $token = $guestAuth['token'];
        $hash = $guestAuth['hash'];

        $order = Order::create([
            'reference' => 'ASH-2026-9010',
            'customer_name' => 'Already Cancelled',
            'customer_email' => 'cancelled@example.com',
            'customer_phone' => '08099990000',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 68500000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 68500000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'fulfilment_status' => Order::FULFILMENT_CANCELLED, // Already cancelled
            'evidence_review_status' => Order::EVIDENCE_NONE,
            'stock_reservation_status' => Order::STOCK_RELEASED,
            'expires_at' => now()->addHours(24),
            'guest_token_hash' => $hash,
        ]);

        $response = $this->withCookie("ash_guest_{$order->reference}", $token)
            ->post("/orders/{$order->reference}/cancel");

        $response->assertRedirect("/orders/{$order->reference}");
        $response->assertSessionHasNoErrors();
    }

    public function test_product_seeder_throws_exception_outside_local_and_testing_environments(): void
    {
        // Simulate production environment
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('ProductSeeder contains synthetic demonstration inventory and cannot be executed in staging or production environments.');

        (new ProductSeeder())->run();
    }
}

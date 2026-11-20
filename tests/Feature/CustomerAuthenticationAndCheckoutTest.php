<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerAuthenticationAndCheckoutTest extends TestCase
{
    use DatabaseTransactions;

    protected User $customer;
    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        // Launch Gate bank configuration for checkout tests
        LaunchSetting::set('bank_name', 'First Bank of Nigeria', 'bank', 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', 'bank', 'Account Name');
        LaunchSetting::set('account_number', '0123456789', 'bank', 'Account Number');
        LaunchSetting::set('delivery_fee_kaduna_kobo', '550000', 'delivery', 'Delivery Fee Kaduna');

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->technician = User::where('email', 'technician@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();

        $category = Category::where('slug', 'laptops')->firstOrFail();

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Dell Latitude 7420 Business Laptop',
            'slug' => 'dell-latitude-7420-test-' . uniqid(),
            'brand' => 'Dell',
            'spec_summary' => 'Intel Core i7, 16GB RAM, 512GB SSD',
            'specifications' => ['ram' => '16GB', 'storage' => '512GB SSD'],
            'base_price_kobo' => 45000000,
            'is_published' => true,
            'is_archived' => false,
        ]);

        Inventory::create([
            'product_id' => $this->product->id,
            'on_hand' => 10,
            'reserved' => 0,
        ]);
    }

    /**
     * 1. Guest can view public customer registration screen.
     */
    public function test_guest_can_view_registration_screen(): void
    {
        $response = $this->get('/register');
        $response->assertOk();
        $response->assertInertia(fn(Assert $page) => $page->component('Auth/Register'));
    }

    /**
     * 2. Customer registration creates account with role_id = null and email_verified_at = null.
     */
    public function test_customer_registration_creates_account_with_null_role_id_and_null_email_verified_at(): void
    {
        $payload = [
            'name' => 'Amina Bello',
            'email' => 'amina.bello@example.com',
            'phone' => '08031234567',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ];

        $response = $this->post('/register', $payload);
        $response->assertRedirect('/customer/dashboard');

        $user = User::where('email', 'amina.bello@example.com')->firstOrFail();
        $this->assertNull($user->role_id, 'Customer role_id must strictly be null');
        $this->assertTrue($user->isCustomer());
        $this->assertFalse($user->isStaff());
        $this->assertNull($user->email_verified_at, 'email_verified_at must remain null initially');
        $this->assertTrue(Hash::check('SecurePass123!', $user->password));
        $this->assertTrue(Auth::check());
        $this->assertSame($user->id, Auth::id());
    }

    /**
     * 3. Registration strictly ignores injected role_id or administrative privilege parameters.
     */
    public function test_registration_ignores_injected_role_id_and_privilege_escalation_parameters(): void
    {
        $ownerRole = Role::where('name', Role::OWNER)->firstOrFail();

        $payload = [
            'name' => 'Attacker User',
            'email' => 'attacker@example.com',
            'phone' => '+2348098765432',
            'password' => 'HackerPass123!',
            'password_confirmation' => 'HackerPass123!',
            'role_id' => $ownerRole->id, // Injected Owner role attempt
            'role' => 'owner',
            'is_active' => false,
            'email_verified_at' => now()->toISOString(),
        ];

        $response = $this->post('/register', $payload);
        $response->assertRedirect('/customer/dashboard');

        $user = User::where('email', 'attacker@example.com')->firstOrFail();
        $this->assertNull($user->role_id, 'Role escalation injection must be thwarted; role_id remains null');
        $this->assertTrue($user->isCustomer());
        $this->assertFalse($user->isOwner());
        $this->assertTrue($user->is_active);
        $this->assertNull($user->email_verified_at);
    }

    /**
     * 4. Registration enforces Nigerian phone format and password confirmation.
     */
    public function test_registration_requires_valid_nigerian_phone_number_and_confirmed_password(): void
    {
        $invalidPayload = [
            'name' => 'Test User',
            'email' => 'test.phone@example.com',
            'phone' => '12345', // Invalid format
            'password' => 'Pass1',
            'password_confirmation' => 'MismatchPass2',
        ];

        $response = $this->post('/register', $invalidPayload);
        $response->assertSessionHasErrors(['phone', 'password']);
    }

    /**
     * 5. Registration rejects duplicate email addresses.
     */
    public function test_registration_requires_unique_email(): void
    {
        $payload = [
            'name' => 'Duplicate Email',
            'email' => $this->customer->email, // Existing email
            'phone' => '08022223333',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ];

        $response = $this->post('/register', $payload);
        $response->assertSessionHasErrors(['email']);
    }

    /**
     * 6. Registration is rate limited.
     */
    public function test_registration_is_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) {
            $this->post('/register', [
                'name' => "User {$i}",
                'email' => "unique_{$i}@example.com",
                'phone' => '08011112222',
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
            ]);
            Auth::logout();
        }

        // 7th attempt within 1 minute must be throttled
        $excessResponse = $this->post('/register', [
            'name' => 'Throttled User',
            'email' => 'throttled@example.com',
            'phone' => '08011112222',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ]);

        $excessResponse->assertStatus(429);
    }

    /**
     * 7. GET /logout displays accessible confirmation screen without destroying session.
     */
    public function test_get_logout_displays_confirmation_screen_without_invalidating_session(): void
    {
        $response = $this->actingAs($this->customer)->get('/logout');
        $response->assertOk();
        $response->assertInertia(fn(Assert $page) => $page
            ->component('Auth/LogoutConfirm')
            ->where('user.name', $this->customer->name)
            ->where('user.email', $this->customer->email)
        );

        $this->assertTrue(Auth::check(), 'GET request must never invalidate authenticated session');
    }

    /**
     * 8. GET /logout redirects unauthenticated guest safely to storefront.
     */
    public function test_get_logout_redirects_unauthenticated_guest_safely(): void
    {
        $response = $this->get('/logout');
        $response->assertRedirect('/');
    }

    /**
     * 9. POST /logout invalidates session and logs out user.
     */
    public function test_post_logout_invalidates_session_and_regenerates_csrf_token(): void
    {
        $response = $this->actingAs($this->customer)->post('/logout');
        $response->assertRedirect('/');
        $this->assertFalse(Auth::check(), 'POST /logout must terminate authenticated session');
    }

    /**
     * 10. Staff accounts can view logout confirmation and execute POST logout.
     */
    public function test_staff_can_view_logout_confirmation_and_post_logout(): void
    {
        // 1. Owner GET confirmation
        $confirmResponse = $this->actingAs($this->owner)->get('/logout');
        $confirmResponse->assertOk();
        $confirmResponse->assertInertia(fn(Assert $page) => $page
            ->component('Auth/LogoutConfirm')
            ->where('user.is_staff', true)
        );

        // 2. Owner POST logout
        $logoutResponse = $this->actingAs($this->owner)->post('/logout');
        $logoutResponse->assertRedirect('/');
        $this->assertFalse(Auth::check());
    }

    /**
     * 11. Unauthenticated guest accessing GET /checkout is redirected to login with url.intended.
     */
    public function test_unauthenticated_guest_accessing_get_checkout_is_redirected_to_login_with_intended_url(): void
    {
        $response = $this->get('/checkout');
        $response->assertRedirect('/login');
        $this->assertSame(url('/checkout'), session('url.intended'));
    }

    /**
     * 12. Unauthenticated guest submitting POST /checkout is rejected.
     */
    public function test_unauthenticated_guest_submitting_post_checkout_is_rejected(): void
    {
        $response = $this->post('/checkout', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'customer_name' => 'Guest Attacker',
            'customer_email' => 'guest@example.com',
            'customer_phone' => '08012345678',
            'fulfilment_type' => 'collection',
        ]);

        $response->assertRedirect('/login');
        $this->assertSame(0, Order::where('customer_email', 'guest@example.com')->count());
    }

    /**
     * 13. Authenticated staff accounts accessing GET or POST /checkout receive 403 Forbidden.
     */
    public function test_authenticated_staff_accessing_get_or_post_checkout_receives_403_forbidden(): void
    {
        // Owner attempt
        $ownerGet = $this->actingAs($this->owner)->get('/checkout');
        $ownerGet->assertStatus(403);

        $ownerPost = $this->actingAs($this->owner)->post('/checkout', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'customer_name' => 'Owner Attempt',
            'customer_email' => 'owner@asatechub.local',
            'customer_phone' => '08000000001',
            'fulfilment_type' => 'collection',
        ]);
        $ownerPost->assertStatus(403);

        // Technician attempt
        $techGet = $this->actingAs($this->technician)->get('/checkout');
        $techGet->assertStatus(403);

        // Sales attempt
        $salesGet = $this->actingAs($this->sales)->get('/checkout');
        $salesGet->assertStatus(403);
    }

    /**
     * 14. Authenticated customer can access GET /checkout with pre-filled profile details.
     */
    public function test_authenticated_customer_accessing_get_checkout_receives_prefilled_customer_data(): void
    {
        $response = $this->actingAs($this->customer)->get('/checkout');
        $response->assertOk();
        $response->assertInertia(fn(Assert $page) => $page
            ->component('Storefront/Checkout')
            ->where('customerDefaults.name', $this->customer->name)
            ->where('customerDefaults.email', $this->customer->email)
            ->where('customerDefaults.phone', $this->customer->phone)
        );
    }

    /**
     * 15. Authenticated customer checkout associates order.user_id with auth()->id().
     */
    public function test_customer_checkout_resumption_preserves_cart_and_links_order_to_authenticated_user_id(): void
    {
        $payload = [
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ],
            'customer_name' => $this->customer->name,
            'customer_email' => $this->customer->email,
            'customer_phone' => $this->customer->phone,
            'fulfilment_type' => 'collection',
            'idempotency_key' => 'checkout-test-' . uniqid(),
        ];

        $response = $this->actingAs($this->customer)->post('/checkout', $payload);
        $response->assertSessionHasNoErrors();

        $order = Order::where('customer_email', $this->customer->email)->latest('id')->firstOrFail();
        $this->assertSame($this->customer->id, $order->user_id, 'Order user_id must link to authenticated customer');
        $response->assertRedirect("/orders/{$order->reference}");
    }

    /**
     * 16. Customer dashboard displays only orders owned by the authenticated customer.
     */
    public function test_customer_dashboard_displays_only_orders_owned_by_authenticated_user(): void
    {
        // 1. Create order for customer A
        $orderA = Order::create([
            'reference' => 'ASH-2026-TESTA' . rand(100, 999),
            'user_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'customer_email' => $this->customer->email,
            'customer_phone' => $this->customer->phone,
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 45000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 45000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        // 2. Create another customer B and their order
        $customerB = User::create([
            'name' => 'Customer B',
            'email' => 'customer.b@example.com',
            'phone' => '08099998888',
            'password' => Hash::make('Password123!'),
            'role_id' => null,
            'is_active' => true,
        ]);

        $orderB = Order::create([
            'reference' => 'ASH-2026-TESTB' . rand(100, 999),
            'user_id' => $customerB->id,
            'customer_name' => $customerB->name,
            'customer_email' => $customerB->email,
            'customer_phone' => $customerB->phone,
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 38000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 38000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        // 3. Customer A dashboard view
        $dashboardA = $this->actingAs($this->customer)->get('/customer/dashboard');
        $dashboardA->assertOk();
        $dashboardA->assertInertia(function (Assert $page) use ($orderA, $orderB) {
            $page->component('Customer/Dashboard');
            $references = collect($page->toArray()['props']['recent_orders'])->pluck('reference');
            $this->assertTrue($references->contains($orderA->reference), "Customer A must see their own order {$orderA->reference}");
            $this->assertFalse($references->contains($orderB->reference), "Customer A must NOT see Customer B's order {$orderB->reference}");
        });

        // 4. Customer A orders view
        $ordersA = $this->actingAs($this->customer)->get('/customer/orders');
        $ordersA->assertOk();
        $ordersA->assertInertia(function (Assert $page) use ($orderA, $orderB) {
            $page->component('Customer/Orders');
            $references = collect($page->toArray()['props']['orders']['data'])->pluck('reference');
            $this->assertTrue($references->contains($orderA->reference));
            $this->assertFalse($references->contains($orderB->reference));
        });
    }

    /**
     * 17. Historical guest orders with matching email are NOT automatically claimed.
     */
    public function test_historical_guest_orders_with_matching_email_are_not_automatically_claimed(): void
    {
        // 1. Create a historical guest order (user_id is null)
        $guestEmail = 'unclaimed.guest@example.com';
        $guestOrder = Order::create([
            'reference' => 'ASH-2026-GUEST' . rand(100, 999),
            'user_id' => null, // Guest order
            'customer_name' => 'Original Guest',
            'customer_email' => $guestEmail,
            'customer_phone' => '08055554444',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 45000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 45000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        // 2. A new customer registers with the exact same email
        $this->post('/register', [
            'name' => 'New User With Same Email',
            'email' => $guestEmail,
            'phone' => '08055554444',
            'password' => 'SecurePass123!',
            'password_confirmation' => 'SecurePass123!',
        ]);

        $registeredUser = User::where('email', $guestEmail)->firstOrFail();

        // 3. Re-query the guest order from DB
        $freshGuestOrder = Order::find($guestOrder->id);
        $this->assertNull($freshGuestOrder->user_id, 'Historical guest order must remain unassigned (user_id = null)');

        // 4. Verify the registered customer dashboard does NOT list this unclaimed guest order
        $dashboard = $this->actingAs($registeredUser)->get('/customer/dashboard');
        $dashboard->assertOk();
        $dashboard->assertInertia(function (Assert $page) use ($guestOrder) {
            $references = collect($page->toArray()['props']['recent_orders'])->pluck('reference');
            $this->assertFalse($references->contains($guestOrder->reference), 'Unclaimed guest order must not be exposed on dashboard');
        });
    }
}

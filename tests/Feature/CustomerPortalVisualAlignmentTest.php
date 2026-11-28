<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Role;
use App\Models\ServiceJob;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CustomerPortalVisualAlignmentTest extends TestCase
{
    use DatabaseTransactions;

    protected User $customer;
    protected User $otherCustomer;
    protected User $owner;
    protected User $sales;
    protected User $technician;

    protected function setUp(): void
    {
        parent::setUp();

        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();
        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->technician = User::where('email', 'technician@asatechub.local')->firstOrFail();

        $this->otherCustomer = User::firstOrCreate(
            ['email' => 'other.customer@asatechub.local'],
            [
                'name' => 'Other Customer',
                'password' => bcrypt('Password123!'),
                'phone' => '08099998888',
                'role_id' => null,
            ]
        );
    }

    /**
     * Test 1: Authenticated customer can access all six customer portal routes.
     */
    public function test_authenticated_customer_can_access_all_six_portal_routes(): void
    {
        $routes = [
            '/customer/dashboard' => 'Customer/Dashboard',
            '/customer/orders' => 'Customer/Orders',
            '/customer/services' => 'Customer/Services',
            '/customer/addresses' => 'Customer/Addresses',
            '/customer/support' => 'Customer/Support',
            '/customer/profile' => 'Customer/Profile',
        ];

        foreach ($routes as $url => $component) {
            $response = $this->actingAs($this->customer)->get($url);
            $response->assertStatus(200);
            $response->assertInertia(fn (Assert $page) => $page->component($component));
        }
    }

    /**
     * Test 2: Unauthenticated guests are redirected to /login for all portal routes.
     */
    public function test_guest_is_redirected_to_login_for_all_customer_routes(): void
    {
        $routes = [
            '/customer/dashboard',
            '/customer/orders',
            '/customer/services',
            '/customer/addresses',
            '/customer/support',
            '/customer/profile',
        ];

        foreach ($routes as $url) {
            $response = $this->get($url);
            $response->assertRedirect('/login');
        }
    }

    /**
     * Test 3: Staff roles (Owner, Sales, Technician) receive 403 Forbidden on customer portal routes.
     */
    public function test_staff_roles_are_forbidden_from_accessing_customer_portal(): void
    {
        $staffMembers = [$this->owner, $this->sales, $this->technician];
        $routes = [
            '/customer/dashboard',
            '/customer/orders',
            '/customer/services',
            '/customer/addresses',
            '/customer/support',
            '/customer/profile',
        ];

        foreach ($staffMembers as $staff) {
            foreach ($routes as $url) {
                $response = $this->actingAs($staff)->get($url);
                $response->assertStatus(403);
            }
        }
    }

    /**
     * Test 4: Strict data isolation — Customer A cannot see Customer B's orders.
     */
    public function test_customer_cannot_see_other_customers_orders(): void
    {
        $orderA = Order::create([
            'reference' => 'ASH-2026-TESTA1',
            'user_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'customer_email' => $this->customer->email,
            'customer_phone' => $this->customer->phone ?? '08000000001',
            'fulfilment_type' => 'delivery',
            'delivery_address' => '10 Ahmadu Bello Way, Kaduna',
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna State',
            'subtotal_kobo' => 15000000,
            'delivery_fee_kobo' => 200000,
            'total_amount_kobo' => 15200000,
            'payment_status' => 'paid',
            'fulfilment_status' => 'processing',
            'expires_at' => now()->addHours(24),
        ]);

        $orderB = Order::create([
            'reference' => 'ASH-2026-TESTB2',
            'user_id' => $this->otherCustomer->id,
            'customer_name' => $this->otherCustomer->name,
            'customer_email' => $this->otherCustomer->email,
            'customer_phone' => $this->otherCustomer->phone ?? '08000000002',
            'fulfilment_type' => 'delivery',
            'delivery_address' => '22 Independence Way, Kaduna',
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna State',
            'subtotal_kobo' => 25000000,
            'delivery_fee_kobo' => 200000,
            'total_amount_kobo' => 25200000,
            'payment_status' => 'paid',
            'fulfilment_status' => 'processing',
            'expires_at' => now()->addHours(24),
        ]);

        // Customer A visits Orders page
        $response = $this->actingAs($this->customer)->get('/customer/orders');
        $response->assertStatus(200);
        $response->assertInertia(function (Assert $page) use ($orderA, $orderB) {
            $page->component('Customer/Orders');
            $references = collect($page->toArray()['props']['orders']['data'])->pluck('reference');
            $this->assertTrue($references->contains($orderA->reference), "Customer A must see order {$orderA->reference}");
            $this->assertFalse($references->contains($orderB->reference), "Customer A must NOT see order {$orderB->reference}");
        });
    }

    /**
     * Test 5: Strict data isolation — Customer A cannot see Customer B's service jobs.
     */
    public function test_customer_cannot_see_other_customers_service_jobs(): void
    {
        $jobA = ServiceJob::create([
            'reference' => 'SRV-2026-TESTA1',
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'customer_email' => $this->customer->email,
            'customer_phone' => $this->customer->phone ?? '08000000001',
            'category' => 'laptops',
            'device_brand' => 'HP',
            'device_model' => 'Spectre x360',
            'service_type' => 'repair',
            'reported_fault' => 'Screen flicker on hinge flex',
            'status' => 'diagnosing',
            'priority' => 'standard',
        ]);

        $jobB = ServiceJob::create([
            'reference' => 'SRV-2026-TESTB2',
            'customer_id' => $this->otherCustomer->id,
            'customer_name' => $this->otherCustomer->name,
            'customer_email' => $this->otherCustomer->email,
            'customer_phone' => $this->otherCustomer->phone ?? '08000000002',
            'category' => 'printers',
            'device_brand' => 'Epson',
            'device_model' => 'L3150',
            'service_type' => 'maintenance',
            'reported_fault' => 'Print head cleaning needed',
            'status' => 'booked',
            'priority' => 'standard',
        ]);

        // Customer A visits Services page
        $response = $this->actingAs($this->customer)->get('/customer/services');
        $response->assertStatus(200);
        $response->assertInertia(function (Assert $page) use ($jobA, $jobB) {
            $page->component('Customer/Services');
            $references = collect($page->toArray()['props']['jobs']['data'])->pluck('reference');
            $this->assertTrue($references->contains($jobA->reference), "Customer A must see job {$jobA->reference}");
            $this->assertFalse($references->contains($jobB->reference), "Customer A must NOT see job {$jobB->reference}");
        });
    }

    /**
     * Test 6: Strict data isolation — Addresses page extracts only the authenticated customer's delivery addresses.
     */
    public function test_addresses_page_extracts_only_authenticated_customer_addresses(): void
    {
        $uniqueAddressA = '77 Yakubu Gowon Way, Kaduna';
        $uniqueAddressB = '99 Constitution Road, Kaduna';

        Order::create([
            'reference' => 'ASH-2026-ADDR1',
            'user_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'customer_email' => $this->customer->email,
            'customer_phone' => $this->customer->phone ?? '08000000001',
            'fulfilment_type' => 'delivery',
            'delivery_address' => $uniqueAddressA,
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna State',
            'subtotal_kobo' => 5000000,
            'delivery_fee_kobo' => 200000,
            'total_amount_kobo' => 5200000,
            'payment_status' => 'paid',
            'fulfilment_status' => 'delivered',
            'expires_at' => now()->addHours(24),
        ]);

        Order::create([
            'reference' => 'ASH-2026-ADDR2',
            'user_id' => $this->otherCustomer->id,
            'customer_name' => $this->otherCustomer->name,
            'customer_email' => $this->otherCustomer->email,
            'customer_phone' => $this->otherCustomer->phone ?? '08000000002',
            'fulfilment_type' => 'delivery',
            'delivery_address' => $uniqueAddressB,
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna State',
            'subtotal_kobo' => 6000000,
            'delivery_fee_kobo' => 200000,
            'total_amount_kobo' => 6200000,
            'payment_status' => 'paid',
            'fulfilment_status' => 'delivered',
            'expires_at' => now()->addHours(24),
        ]);

        $response = $this->actingAs($this->customer)->get('/customer/addresses');
        $response->assertStatus(200);
        $response->assertInertia(function (Assert $page) use ($uniqueAddressA, $uniqueAddressB) {
            $page->component('Customer/Addresses');
            $addresses = collect($page->toArray()['props']['recent_addresses'])->pluck('full_address');
            $this->assertTrue($addresses->contains($uniqueAddressA));
            $this->assertFalse($addresses->contains($uniqueAddressB));
        });
    }

    /**
     * Test 7: CustomerLayout component integrity and emoji exclusion.
     */
    public function test_customer_layout_contains_all_six_destinations_and_zero_emojis(): void
    {
        $layoutSource = file_get_contents(resource_path('js/Layouts/CustomerLayout.tsx'));

        // Must define all 6 destinations
        $this->assertStringContainsString('Overview', $layoutSource);
        $this->assertStringContainsString('My Orders', $layoutSource);
        $this->assertStringContainsString('Repairs & Services', $layoutSource);
        $this->assertStringContainsString('Addresses', $layoutSource);
        $this->assertStringContainsString('Support', $layoutSource);
        $this->assertStringContainsString('Profile / Security', $layoutSource);

        // Must contain SVG icons
        $this->assertStringContainsString('<svg', $layoutSource);
        $this->assertStringContainsString('customer-nav-icon', $layoutSource);

        // Must contain responsive mobile navigation elements
        $this->assertStringContainsString('customer-mobile-bar', $layoutSource);
        $this->assertStringContainsString('customer-mobile-menu-btn', $layoutSource);
        $this->assertStringContainsString('customer-mobile-drawer', $layoutSource);

        // Verify zero Unicode emojis in layout source
        $this->assertEquals(0, preg_match('/[\x{1F300}-\x{1F9FF}]/u', $layoutSource), 'CustomerLayout must contain zero Unicode emojis');
    }

    /**
     * Test 8: Non-implication & truthful presentation invariants in Support and Addresses views.
     */
    public function test_portal_views_contain_truthful_guidance_and_zero_emojis(): void
    {
        $supportSource = file_get_contents(resource_path('js/Pages/Customer/Support.tsx'));
        $addressesSource = file_get_contents(resource_path('js/Pages/Customer/Addresses.tsx'));
        $profileSource = file_get_contents(resource_path('js/Pages/Customer/Profile.tsx'));

        // Support view must avoid internal placeholder, avoid claiming channels/centre already active, and state Phase 5 roadmap
        $this->assertStringNotContainsString('[CLIENT TO SUPPLY]', $supportSource, 'Support view must not expose internal placeholder to customers');
        $this->assertStringNotContainsString('verified voice, email, and in-person assistance', $supportSource);
        $this->assertStringContainsString('Contact details are currently being finalized', $supportSource);
        $this->assertStringContainsString('Available contact channels will appear here once confirmed by ASATECHUB', $supportSource);
        $this->assertStringContainsString('portal-cards-grid', $supportSource);
        $this->assertStringContainsString('Phase 5 Roadmap', $supportSource);

        // Addresses view must describe delivery-only saved address book, responsive grid, and zero billing inputs
        $this->assertStringContainsString('Saved Delivery Addresses', $addressesSource);
        $this->assertStringContainsString('Save delivery addresses for faster checkout', $addressesSource);
        $this->assertStringContainsString('no billing addresses are collected', $addressesSource);
        $this->assertStringContainsString('portal-cards-grid', $addressesSource);
        $this->assertStringContainsString('<form', $addressesSource, 'Stage 5.1 Addresses view must render address book form');
        $this->assertStringNotContainsString('name="billing', strtolower($addressesSource));

        // Profile view must expose real server-backed profile & password forms and truthful non-misleading notification policy
        $this->assertStringContainsString('/customer/profile', $profileSource);
        $this->assertStringContainsString('/customer/profile/password', $profileSource);
        $this->assertStringNotContainsString('/customer/profile/notifications', $profileSource);
        $this->assertStringNotContainsString('pref-order-updates', $profileSource);
        $this->assertStringContainsString('type="password"', $profileSource, 'Stage 5.1 Profile view must render password update form');
        $this->assertStringContainsString('never suppresses payment, receipt, or expiry emails', $profileSource);

        // Zero Unicode emojis in these views
        $this->assertEquals(0, preg_match('/[\x{1F300}-\x{1F9FF}]/u', $supportSource));
        $this->assertEquals(0, preg_match('/[\x{1F300}-\x{1F9FF}]/u', $addressesSource));
        $this->assertEquals(0, preg_match('/[\x{1F300}-\x{1F9FF}]/u', $profileSource));
    }

    /**
     * Test 9: CSS styling rules for customer portal, responsive grids, and >=44px touch targets.
     */
    public function test_account_css_defines_portal_grid_and_responsive_tokens(): void
    {
        $cssSource = file_get_contents(resource_path('css/pages/account.css'));

        $this->assertStringContainsString('.customer-portal-grid', $cssSource);
        $this->assertStringContainsString('.customer-sidebar', $cssSource);
        $this->assertStringContainsString('.customer-nav-link.active', $cssSource);
        $this->assertStringContainsString('.portal-cards-grid', $cssSource);
        $this->assertStringContainsString('min(100%, 240px)', $cssSource);
        $this->assertStringContainsString('--color-cyan', $cssSource);
        $this->assertStringContainsString('--color-navy', $cssSource);
        $this->assertStringContainsString('@media (max-width: 800px)', $cssSource);
        $this->assertStringNotContainsString('min-height: 40px', $cssSource, 'Mobile menu toggle must enforce >=44px minimum touch target');
    }
}

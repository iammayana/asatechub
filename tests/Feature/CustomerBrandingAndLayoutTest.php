<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class CustomerBrandingAndLayoutTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->technician = User::where('email', 'technician@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();
    }

    /**
     * CR-01: Login branding and corporate framing.
     */
    public function test_login_page_renders_official_brand_logo_and_storefront_return_link(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);

        // Verify Inertia page component is delivered
        $response->assertInertia(fn ($page) => $page->component('Auth/Login'));

        $source = file_get_contents(resource_path('js/Pages/Auth/Login.tsx'));

        // Must render approved horizontal brand logo
        $this->assertStringContainsString('asatechub-horizontal-no-tagline.webp', $source);
        $this->assertStringContainsString('asatechub-horizontal-no-tagline.png', $source);

        // Must render Return to Storefront link
        $this->assertStringContainsString('Return to Storefront', $source);

        // Must NOT render obsolete Foundation Overview link
        $this->assertStringNotContainsString('Return to Foundation Overview', $source);
    }

    /**
     * CR-07: Synthetic test accounts and passwords must be completely removed.
     */
    public function test_login_page_does_not_contain_synthetic_credentials_or_quick_fill_controls(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);

        $source = file_get_contents(resource_path('js/Pages/Auth/Login.tsx'));

        // Must NOT expose demonstration accounts, quick-fill buttons or passwords in source
        $this->assertStringNotContainsString('Synthetic Test Accounts', $source);
        $this->assertStringNotContainsString('fillCredentials', $source);
        $this->assertStringNotContainsString('Password123!', $source);
    }

    /**
     * CR-02: Obsolete storefront topbar announcement strip must be absent.
     */
    public function test_storefront_does_not_render_obsolete_topbar_announcement_strip(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page->component('Storefront/Home'));

        $layoutSource = file_get_contents(resource_path('js/Layouts/StorefrontLayout.tsx'));

        // Topbar announcement elements must not be present
        $this->assertStringNotContainsString('<header className="topbar">', $layoutSource);
        $this->assertStringNotContainsString('Manual Bank Transfer v1.0', $layoutSource);

        // Must render primary navigation with official brand logo
        $this->assertStringContainsString('asatechub-horizontal-no-tagline.webp', $layoutSource);
        $this->assertStringContainsString('Shop Catalog', $layoutSource);
        $this->assertStringContainsString('Track Order', $layoutSource);
    }

    /**
     * CR-03: Storefront footer renders official horizontal raster logo.
     */
    public function test_storefront_footer_renders_official_corporate_brand_logo(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);

        $layoutSource = file_get_contents(resource_path('js/Layouts/StorefrontLayout.tsx'));

        // Footer must include container with the approved brand logo
        $this->assertStringContainsString('footer-brand-logo-container', $layoutSource);
        $this->assertStringContainsString('asatechub-horizontal-no-tagline.webp', $layoutSource);
    }

    /**
     * Unified authentication invariants: role-based redirects.
     */
    public function test_unified_login_redirects_owner_to_admin_dashboard(): void
    {
        $response = $this->post('/login', [
            'email' => $this->owner->email,
            'password' => 'Password123!',
        ]);

        $response->assertRedirect(route('admin.dashboard'));
        $this->assertAuthenticatedAs($this->owner);
    }

    public function test_unified_login_redirects_sales_to_sales_dashboard(): void
    {
        $response = $this->post('/login', [
            'email' => $this->sales->email,
            'password' => 'Password123!',
        ]);

        $response->assertRedirect(route('admin.sales.dashboard'));
        $this->assertAuthenticatedAs($this->sales);
    }

    public function test_unified_login_redirects_technician_to_technician_jobs(): void
    {
        $response = $this->post('/login', [
            'email' => $this->technician->email,
            'password' => 'Password123!',
        ]);

        $response->assertRedirect(route('admin.technician.jobs'));
        $this->assertAuthenticatedAs($this->technician);
    }

    public function test_unified_login_redirects_customer_to_home(): void
    {
        $response = $this->post('/login', [
            'email' => $this->customer->email,
            'password' => 'Password123!',
        ]);

        $response->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($this->customer);
    }

    public function test_invalid_login_credentials_fail_with_validation_error(): void
    {
        $response = $this->post('/login', [
            'email' => 'invalid@asatechub.local',
            'password' => 'WrongPassword!',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    /**
     * CR-04: Responsive navigation structure with mobile toggle and drawer.
     */
    public function test_storefront_navigation_includes_mobile_menu_toggle_and_responsive_drawer(): void
    {
        $response = $this->get('/');
        $response->assertStatus(200);

        $layoutSource = file_get_contents(resource_path('js/Layouts/StorefrontLayout.tsx'));
        $cssSource = file_get_contents(resource_path('css/pages/storefront.css'));

        // Layout must have container, toggle button, and mobile drawer elements
        $this->assertStringContainsString('main-nav-container', $layoutSource);
        $this->assertStringContainsString('nav-mobile-toggle', $layoutSource);
        $this->assertStringContainsString('mobile-nav-drawer', $layoutSource);
        $this->assertStringContainsString('aria-controls="mobile-nav-menu"', $layoutSource);

        // CSS must specify mobile breakpoint rules
        $this->assertStringContainsString('@media (max-width: 768px)', $cssSource);
        $this->assertStringContainsString('.nav-mobile-toggle', $cssSource);
        $this->assertStringContainsString('.mobile-nav-drawer', $cssSource);
    }
}

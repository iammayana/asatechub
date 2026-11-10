<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockAlert;
use App\Models\StockCount;
use App\Models\StockIn;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminDashboardTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Category $category;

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

        $this->category = Category::firstOrCreate(
            ['slug' => 'laptops'],
            ['name' => 'Laptops', 'description' => 'Laptops category', 'is_active' => true]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Route Access & Role Boundary Tests
    |--------------------------------------------------------------------------
    */

    public function test_owner_can_access_admin_dashboard(): void
    {
        $response = $this->actingAs($this->owner)->get('/admin/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->has('metrics')
            ->has('recent_activity')
        );
    }

    public function test_sales_can_access_admin_dashboard(): void
    {
        $response = $this->actingAs($this->sales)->get('/admin/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->has('metrics')
            ->has('recent_activity')
        );
    }

    public function test_technician_is_denied_access_to_admin_dashboard(): void
    {
        $response = $this->actingAs($this->technician)->get('/admin/dashboard');

        $response->assertStatus(403);
    }

    public function test_customer_is_denied_access_to_admin_dashboard(): void
    {
        $response = $this->actingAs($this->customer)->get('/admin/dashboard');

        $response->assertStatus(403);
    }

    public function test_guest_is_redirected_to_login_from_admin_dashboard(): void
    {
        $response = $this->get('/admin/dashboard');

        $response->assertRedirect('/login');
    }

    /*
    |--------------------------------------------------------------------------
    | Backward-Compatibility with Existing Phase 0/1 Routes
    |--------------------------------------------------------------------------
    */

    public function test_existing_admin_products_route_remains_functional_for_owner_and_sales(): void
    {
        $ownerResponse = $this->actingAs($this->owner)->get('/admin/products');
        $ownerResponse->assertStatus(200);
        $ownerResponse->assertInertia(fn (Assert $page) => $page->component('Admin/Products/Index'));

        $salesResponse = $this->actingAs($this->sales)->get('/admin/products');
        $salesResponse->assertStatus(200);
        $salesResponse->assertInertia(fn (Assert $page) => $page->component('Admin/Products/Index'));
    }

    public function test_existing_technician_landing_route_remains_functional(): void
    {
        $response = $this->actingAs($this->technician)->get('/admin/technician/jobs');

        $response->assertStatus(200);
        $response->assertJsonFragment([
            'status' => 'authorized',
            'role' => 'technician',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Post-Login Redirection & Intended URL Sanitization
    |--------------------------------------------------------------------------
    */

    public function test_owner_and_sales_login_redirects_to_respective_dashboards(): void
    {
        // Owner login
        $response = $this->post('/login', [
            'email' => $this->owner->email,
            'password' => 'password',
        ]);
        $response->assertRedirect('/admin/dashboard');

        auth()->logout();

        // Sales login
        $response = $this->post('/login', [
            'email' => $this->sales->email,
            'password' => 'password',
        ]);
        $response->assertRedirect('/admin/sales/dashboard');
    }

    public function test_technician_login_redirects_to_technician_jobs(): void
    {
        $response = $this->post('/login', [
            'email' => $this->technician->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/admin/technician/jobs');
    }

    public function test_sales_intended_owner_only_url_is_sanitized_to_sales_dashboard(): void
    {
        session(['url.intended' => '/admin/bank-settings']);

        $response = $this->post('/login', [
            'email' => $this->sales->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/admin/sales/dashboard');
    }

    public function test_technician_intended_shop_admin_url_is_sanitized_to_technician_jobs(): void
    {
        session(['url.intended' => '/admin/dashboard']);

        $response = $this->post('/login', [
            'email' => $this->technician->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/admin/technician/jobs');
    }

    public function test_external_intended_url_is_discarded_to_admin_dashboard(): void
    {
        session(['url.intended' => 'https://malicious-external-phishing.com/steal']);

        $response = $this->post('/login', [
            'email' => $this->owner->email,
            'password' => 'password',
        ]);

        $response->assertRedirect('/admin/dashboard');
    }

    /*
    |--------------------------------------------------------------------------
    | Real Metric Queries & Data Accuracy
    |--------------------------------------------------------------------------
    */

    public function test_dashboard_returns_accurate_real_metrics_from_database(): void
    {
        $initialTotal = Product::count();
        $initialPublished = Product::where('is_published', true)->count();
        $initialDraft = Product::where('is_draft', true)->count();
        $initialArchived = Product::where('is_archived', true)->count();
        $initialOpenAlerts = StockAlert::open()->count();
        $initialPendingStockIns = StockIn::where('status', StockIn::STATUS_PENDING)->count();
        $initialPendingStockCounts = StockCount::where('status', StockCount::STATUS_SUBMITTED)->count();

        // Create 2 published products, 1 draft, 1 archived
        $p1 = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Laptop Alpha',
            'brand' => 'Dell',
            'model' => 'Latitude 7420',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i7, 16GB, 512GB',
            'specifications' => [],
            'slug' => 'laptop-alpha-' . uniqid(),
            'sku' => 'LAP-ALP-' . uniqid(),
            'base_price_kobo' => 25000000,
            'cost_price_kobo' => 20000000,
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);
        Inventory::create([
            'product_id' => $p1->id,
            'on_hand' => 10,
            'reserved' => 0,
            'low_stock_threshold' => 3,
        ]);

        $p2 = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Laptop Beta',
            'brand' => 'HP',
            'model' => 'EliteBook 840',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i5, 8GB, 256GB',
            'specifications' => [],
            'slug' => 'laptop-beta-' . uniqid(),
            'sku' => 'LAP-BET-' . uniqid(),
            'base_price_kobo' => 30000000,
            'cost_price_kobo' => 25000000,
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);
        Inventory::create([
            'product_id' => $p2->id,
            'on_hand' => 2,
            'reserved' => 0,
            'low_stock_threshold' => 5,
        ]);

        $p3 = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Draft Laptop',
            'brand' => 'Lenovo',
            'model' => 'ThinkPad T14',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i5, 16GB, 512GB',
            'specifications' => [],
            'slug' => 'draft-laptop-' . uniqid(),
            'sku' => 'LAP-DFT-' . uniqid(),
            'base_price_kobo' => 15000000,
            'is_published' => false,
            'is_draft' => true,
            'is_archived' => false,
        ]);
        Inventory::create([
            'product_id' => $p3->id,
            'on_hand' => 0,
            'reserved' => 0,
            'low_stock_threshold' => 2,
        ]);

        $p4 = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Archived Laptop',
            'brand' => 'Asus',
            'model' => 'ZenBook 14',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i7, 16GB, 1TB',
            'specifications' => [],
            'slug' => 'archived-laptop-' . uniqid(),
            'sku' => 'LAP-ARC-' . uniqid(),
            'base_price_kobo' => 10000000,
            'is_published' => false,
            'is_draft' => false,
            'is_archived' => true,
        ]);
        Inventory::create([
            'product_id' => $p4->id,
            'on_hand' => 0,
            'reserved' => 0,
            'low_stock_threshold' => 1,
        ]);

        // Create 1 open stock alert
        StockAlert::create([
            'alertable_type' => Product::class,
            'alertable_id' => $p2->id,
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 5,
            'metric_at_breach' => 2,
            'status' => StockAlert::STATUS_NEW,
        ]);

        // Create 1 pending stock-in
        StockIn::create([
            'reference' => 'REC-2026-' . strtoupper(bin2hex(random_bytes(3))),
            'product_id' => $p1->id,
            'quantity_received' => 5,
            'status' => StockIn::STATUS_PENDING,
            'created_by_staff_id' => $this->sales->id,
        ]);

        // Create 1 submitted stock-count
        StockCount::create([
            'count_reference' => 'STK-2026-' . strtoupper(bin2hex(random_bytes(3))),
            'status' => StockCount::STATUS_SUBMITTED,
            'created_by_staff_id' => $this->sales->id,
            'submitted_at' => now(),
        ]);

        $response = $this->actingAs($this->owner)->get('/admin/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('metrics.total_products', $initialTotal + 4)
            ->where('metrics.published_products', $initialPublished + 2)
            ->where('metrics.draft_products', $initialDraft + 1)
            ->where('metrics.archived_products', $initialArchived + 1)
            ->where('metrics.open_alerts', $initialOpenAlerts + 1)
            ->where('metrics.pending_stock_ins', $initialPendingStockIns + 1)
            ->where('metrics.pending_stock_counts', $initialPendingStockCounts + 1)
        );
    }

    public function test_dashboard_handles_empty_database_state_gracefully(): void
    {
        // Delete all dependent product & audit data in foreign key order inside transaction
        \Illuminate\Support\Facades\DB::table('order_items')->delete();
        \Illuminate\Support\Facades\DB::table('inventory_movements')->delete();
        \Illuminate\Support\Facades\DB::table('stock_count_items')->delete();
        \Illuminate\Support\Facades\DB::table('stock_counts')->delete();
        \Illuminate\Support\Facades\DB::table('stock_ins')->delete();
        \Illuminate\Support\Facades\DB::table('stock_alerts')->delete();
        \Illuminate\Support\Facades\DB::table('inventories')->delete();
        \Illuminate\Support\Facades\DB::table('product_images')->delete();
        \Illuminate\Support\Facades\DB::table('products')->delete();
        \Illuminate\Support\Facades\DB::table('audit_logs')->delete();

        $response = $this->actingAs($this->sales)->get('/admin/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Dashboard')
            ->where('metrics.total_products', 0)
            ->where('metrics.published_products', 0)
            ->where('metrics.draft_products', 0)
            ->where('metrics.archived_products', 0)
            ->where('metrics.open_alerts', 0)
            ->where('metrics.pending_stock_ins', 0)
            ->where('metrics.pending_stock_counts', 0)
            ->where('recent_activity', [])
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Inertia Prop Confidentiality & Security Boundaries
    |--------------------------------------------------------------------------
    */

    public function test_dashboard_props_do_not_leak_confidential_costs_or_secrets(): void
    {
        // Record an operational audit log with cost information
        AuditLog::create([
            'user_id' => $this->owner->id,
            'action' => 'product.created',
            'auditable_type' => Product::class,
            'auditable_id' => 99,
            'new_values' => [
                'name' => 'Secret Cost Laptop',
                'cost_price_kobo' => 20000000,
                'supplier_cost_kobo' => 19000000,
                'token' => 'super_secret_bearer_token',
                'password' => 'secret_hash',
            ],
            'ip_address' => '127.0.0.1',
        ]);

        // Sales inspects dashboard
        $response = $this->actingAs($this->sales)->get('/admin/dashboard');

        $response->assertStatus(200);

        // Assert response does NOT contain secrets or cost keys in serialized content
        $content = $response->getContent();

        $this->assertStringNotContainsString('20000000', $content);
        $this->assertStringNotContainsString('19000000', $content);
        $this->assertStringNotContainsString('super_secret_bearer_token', $content);
        $this->assertStringNotContainsString('cost_price_kobo', $content);
        $this->assertStringNotContainsString('supplier_cost_kobo', $content);
    }
}

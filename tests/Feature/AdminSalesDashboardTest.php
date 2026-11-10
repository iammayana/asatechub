<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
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

class AdminSalesDashboardTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Category $category;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Business Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales Staff']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Service Technician']);

        $this->owner = User::factory()->create([
            'role_id' => $ownerRole->id,
            'is_active' => true,
            'password' => bcrypt('Password123!'),
        ]);

        $this->sales = User::factory()->create([
            'role_id' => $salesRole->id,
            'is_active' => true,
            'password' => bcrypt('Password123!'),
        ]);

        $this->technician = User::factory()->create([
            'role_id' => $techRole->id,
            'is_active' => true,
            'password' => bcrypt('Password123!'),
        ]);

        $this->customer = User::factory()->create([
            'role_id' => null,
            'is_active' => true,
            'password' => bcrypt('Password123!'),
        ]);

        $this->category = Category::firstOrCreate(
            ['slug' => 'test-laptops'],
            ['name' => 'Test Laptops', 'description' => 'Test laptops category']
        );

        $this->product = Product::create([
            'category_id' => $this->category->id,
            'name' => 'HP EliteBook 840 G8',
            'brand' => 'HP',
            'slug' => 'hp-elitebook-840-g8-' . uniqid(),
            'sku' => 'LAP-HP-ELITE-' . uniqid(),
            'base_price_kobo' => 55000000,
            'compare_at_price_kobo' => 60000000,
            'cost_price_kobo' => 42000000, // Strictly Owner-only
            'spec_summary' => '16GB RAM, 512GB SSD, Intel Core i7',
            'is_published' => true,
            'is_featured' => false,
            'specifications' => ['ram' => '16GB', 'ssd' => '512GB'],
        ]);

        Inventory::create([
            'product_id' => $this->product->id,
            'on_hand' => 10,
            'reserved' => 2,
            'low_stock_threshold' => 3,
            'movement_version' => 1,
        ]);
    }

    public function test_sales_staff_can_access_sales_dashboard(): void
    {
        $response = $this->actingAs($this->sales)
            ->get('/admin/sales/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Sales/Dashboard')
            ->has('metrics')
            ->has('catalog_products')
            ->has('recent_activity')
            ->has('routes')
        );
    }

    public function test_owner_can_access_sales_dashboard_for_operational_inspection(): void
    {
        $response = $this->actingAs($this->owner)
            ->get('/admin/sales/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Sales/Dashboard')
        );
    }

    public function test_technician_is_denied_from_sales_dashboard(): void
    {
        $response = $this->actingAs($this->technician)
            ->get('/admin/sales/dashboard');

        $response->assertStatus(403);
    }

    public function test_customer_is_denied_from_sales_dashboard(): void
    {
        $response = $this->actingAs($this->customer)
            ->get('/admin/sales/dashboard');

        $response->assertStatus(403);
    }

    public function test_unauthenticated_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/admin/sales/dashboard');

        $response->assertStatus(302);
        $response->assertRedirect('/login');
    }

    public function test_sales_dashboard_strictly_omits_cost_price_and_margins_from_props(): void
    {
        $response = $this->actingAs($this->sales)
            ->get('/admin/sales/dashboard?search=' . urlencode($this->product->name));

        $response->assertStatus(200);

        // Verify that catalog_products exposes base_price_kobo and base_price_formatted
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Sales/Dashboard')
            ->where('catalog_products.0.base_price_kobo', 55000000)
            ->where('catalog_products.0.base_price_formatted', '₦550,000.00')
            ->where('catalog_products.0.available', 8) // 10 on_hand - 2 reserved
        );

        // JSON string audit: cost_price_kobo and supplier_cost_kobo must never appear
        $content = $response->getContent();
        $this->assertStringNotContainsString('cost_price_kobo', (string) $content);
        $this->assertStringNotContainsString('supplier_cost_kobo', (string) $content);
        $this->assertStringNotContainsString('42000000', (string) $content);
    }

    public function test_sales_user_redirects_to_sales_dashboard_upon_login(): void
    {
        $response = $this->post('/login', [
            'email' => $this->sales->email,
            'password' => 'Password123!',
        ]);

        $response->assertStatus(302);
        $response->assertRedirect('/admin/sales/dashboard');
    }

    public function test_owner_user_redirects_to_admin_dashboard_upon_login(): void
    {
        $response = $this->post('/login', [
            'email' => $this->owner->email,
            'password' => 'Password123!',
        ]);

        $response->assertStatus(302);
        $response->assertRedirect('/admin/dashboard');
    }

    public function test_sales_intended_url_to_owner_only_routes_is_safely_sanitized(): void
    {
        // Sales tries to visit /admin/staff (Owner-only), gets redirected to /login with intended URL
        $response = $this->withSession(['url.intended' => 'http://localhost:8000/admin/staff'])
            ->post('/login', [
                'email' => $this->sales->email,
                'password' => 'Password123!',
            ]);

        $response->assertStatus(302);
        // The illicit intended URL is discarded; Sales is safely redirected to Sales Dashboard
        $response->assertRedirect('/admin/sales/dashboard');
    }

    public function test_sales_dashboard_aggregates_real_kpis_accurately(): void
    {
        // 1. Create order awaiting verification
        Order::create([
            'reference' => 'ASH-TEST-' . uniqid(),
            'user_id' => $this->customer->id,
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@asatechub.local',
            'customer_phone' => '08012345678',
            'delivery_address' => 'Kaduna, Nigeria',
            'fulfilment_type' => 'delivery',
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'subtotal_kobo' => 55000000,
            'delivery_fee_kobo' => 300000,
            'total_amount_kobo' => 55300000,
            'currency' => 'NGN',
            'expires_at' => now()->addHours(24),
            'payment_deadline_at' => now()->addHours(24),
        ]);

        // 2. Create open stock alert
        StockAlert::create([
            'alertable_type' => Product::class,
            'alertable_id' => $this->product->id,
            'kind' => StockAlert::KIND_SHOP_PRODUCT,
            'threshold' => 3,
            'metric_at_breach' => 2,
            'status' => StockAlert::STATUS_NEW,
        ]);

        // 3. Create pending restock
        StockIn::create([
            'reference' => 'STK-IN-TEST-' . uniqid(),
            'product_id' => $this->product->id,
            'quantity_received' => 5,
            'supplier_cost_kobo' => 40000000,
            'supplier_name' => 'HP Authorized Distributor',
            'delivery_reference' => 'DEL-999',
            'status' => StockIn::STATUS_PENDING,
            'created_by_staff_id' => $this->sales->id,
        ]);

        // 4. Create draft stock count session with snapshot item
        $count = StockCount::create([
            'count_reference' => 'STK-CNT-TEST-' . uniqid(),
            'status' => StockCount::STATUS_DRAFT,
            'created_by_staff_id' => $this->sales->id,
        ]);

        StockCountItem::create([
            'stock_count_id' => $count->id,
            'product_id' => $this->product->id,
            'snapshot_on_hand' => 10,
            'snapshot_reserved' => 2,
            'snapshot_version' => 1,
            'snapshot_captured_at' => now(),
            'counted_quantity' => 9,
            'difference' => -1,
            'reason_code' => 'damaged_faulty',
        ]);

        $response = $this->actingAs($this->sales)
            ->get('/admin/sales/dashboard');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Sales/Dashboard')
            ->where('metrics.orders_awaiting_verification', fn ($val) => $val >= 1)
            ->where('metrics.open_alerts', fn ($val) => $val >= 1)
            ->where('metrics.pending_restocks', fn ($val) => $val >= 1)
            ->where('metrics.draft_counts', fn ($val) => $val >= 1)
            ->where('active_draft_session.count_reference', $count->count_reference)
            ->where('active_draft_session.total_items', 1)
            ->where('active_draft_session.counted_items', 1)
            ->where('active_draft_session.discrepancies_count', 1)
            ->where('active_draft_session.url', route('admin.inventory.counts.show', ['stockCount' => $count->count_reference]))
        );
    }
}

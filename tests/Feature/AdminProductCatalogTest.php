<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminProductCatalogTest extends TestCase
{
    use \Illuminate\Foundation\Testing\DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Category $laptopCategory;
    protected Category $desktopCategory;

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

        $this->laptopCategory = Category::firstOrCreate(
            ['slug' => 'laptops'],
            ['name' => 'Laptops', 'description' => 'Laptop computers', 'display_order' => 1, 'is_active' => true]
        );

        $this->desktopCategory = Category::firstOrCreate(
            ['slug' => 'desktops'],
            ['name' => 'Desktops', 'description' => 'Desktop workstations', 'display_order' => 2, 'is_active' => true]
        );

        // Clear existing product fixtures inside the transaction for predictable testing
        \Illuminate\Support\Facades\DB::table('order_items')->delete();
        \Illuminate\Support\Facades\DB::table('inventory_movements')->delete();
        \Illuminate\Support\Facades\DB::table('stock_count_items')->delete();
        \Illuminate\Support\Facades\DB::table('stock_counts')->delete();
        \Illuminate\Support\Facades\DB::table('stock_ins')->delete();
        \Illuminate\Support\Facades\DB::table('stock_alerts')->delete();
        \Illuminate\Support\Facades\DB::table('inventories')->delete();
        \Illuminate\Support\Facades\DB::table('product_images')->delete();
        \Illuminate\Support\Facades\DB::table('products')->delete();
    }

    private function createProductWithInventory(
        string $name,
        string $sku,
        Category $category,
        int $basePriceKobo,
        int $costPriceKobo,
        int $onHand,
        int $reserved,
        int $threshold = 2,
        bool $isPublished = true,
        bool $isDraft = false,
        bool $isArchived = false
    ): Product {
        $product = Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => \Illuminate\Support\Str::slug($name) . '-' . uniqid(),
            'sku' => $sku,
            'brand' => 'Dell',
            'model' => 'Precision',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i7, 16GB, 512GB SSD',
            'specifications' => ['ram' => '16GB'],
            'base_price_kobo' => $basePriceKobo,
            'cost_price_kobo' => $costPriceKobo,
            'is_published' => $isPublished,
            'is_draft' => $isDraft,
            'is_archived' => $isArchived,
        ]);

        Inventory::create([
            'product_id' => $product->id,
            'on_hand' => $onHand,
            'reserved' => $reserved,
            'low_stock_threshold' => $threshold,
        ]);

        return $product;
    }

    /*
    |--------------------------------------------------------------------------
    | Role Authorization & Isolation
    |--------------------------------------------------------------------------
    */

    public function test_owner_can_access_product_catalog(): void
    {
        $this->createProductWithInventory('Latitude 7420', 'LAP-001', $this->laptopCategory, 25000000, 20000000, 10, 2);

        $response = $this->actingAs($this->owner)->get('/admin/products');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Index')
            ->has('products.data', 1)
            ->where('canManageCosts', true)
        );
    }

    public function test_sales_can_access_product_catalog_without_cost_privileges(): void
    {
        $this->createProductWithInventory('Latitude 7420', 'LAP-001', $this->laptopCategory, 25000000, 20000000, 10, 2);

        $response = $this->actingAs($this->sales)->get('/admin/products');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Index')
            ->has('products.data', 1)
            ->where('canManageCosts', false)
        );
    }

    public function test_technician_is_denied_access_to_product_catalog(): void
    {
        $response = $this->actingAs($this->technician)->get('/admin/products');

        $response->assertStatus(403);
    }

    public function test_customer_is_denied_access_to_product_catalog(): void
    {
        $response = $this->actingAs($this->customer)->get('/admin/products');

        $response->assertStatus(403);
    }

    public function test_guest_is_redirected_to_login_when_accessing_product_catalog(): void
    {
        $response = $this->get('/admin/products');

        $response->assertRedirect('/login');
    }

    /*
    |--------------------------------------------------------------------------
    | Inertia Protocol & Navigation Responses
    |--------------------------------------------------------------------------
    */

    public function test_product_catalog_handles_inertia_request_headers_truthfully(): void
    {
        $version = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $headers = ['X-Inertia' => 'true'];
        if ($version) {
            $headers['X-Inertia-Version'] = $version;
        }

        $response = $this->actingAs($this->owner)->get('/admin/products', $headers);

        $response->assertStatus(200);
        $response->assertHeader('X-Inertia', 'true');
        $this->assertStringNotContainsString('Product administration landing access granted', $response->getContent());
    }

    /*
    |--------------------------------------------------------------------------
    | Confidentiality: Owner Cost Visibility vs Sales Cost Redaction
    |--------------------------------------------------------------------------
    */

    public function test_owner_receives_cost_price_and_calculated_margins(): void
    {
        $this->createProductWithInventory('Latitude 7420', 'LAP-001', $this->laptopCategory, 25000000, 20000000, 10, 0);

        $response = $this->actingAs($this->owner)->get('/admin/products');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Index')
            ->where('products.data.0.cost_price_kobo', 20000000)
            ->where('products.data.0.cost_price_formatted', '₦200,000')
            ->where('products.data.0.margin_percent', fn ($val) => (float) $val === 20.0)
            ->where('canManageCosts', true)
        );
    }

    public function test_sales_never_receives_cost_price_or_margin_in_props(): void
    {
        $this->createProductWithInventory('Latitude 7420', 'LAP-001', $this->laptopCategory, 25000000, 20000000, 10, 0);

        $response = $this->actingAs($this->sales)->get('/admin/products');

        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Index')
            ->missing('products.data.0.cost_price_kobo')
            ->missing('products.data.0.cost_price_formatted')
            ->missing('products.data.0.margin_percent')
            ->where('canManageCosts', false)
        );

        // Raw content assertion: serialized JSON string must NOT contain 20000000 or cost_price_kobo
        $content = $response->getContent();
        $this->assertStringNotContainsString('20000000', $content);
        $this->assertStringNotContainsString('"cost_price_kobo"', $content);
        $this->assertStringNotContainsString('"margin_percent"', $content);
    }

    /*
    |--------------------------------------------------------------------------
    | Search and Filtering Capabilities
    |--------------------------------------------------------------------------
    */

    public function test_catalog_can_be_filtered_by_search_query(): void
    {
        $this->createProductWithInventory('Alpha Laptop', 'SKU-ALPHA', $this->laptopCategory, 20000000, 15000000, 5, 0);
        $this->createProductWithInventory('Beta Desktop', 'SKU-BETA', $this->desktopCategory, 30000000, 25000000, 5, 0);

        // Search by name
        $response = $this->actingAs($this->sales)->get('/admin/products?search=Alpha');
        $response->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.name', 'Alpha Laptop')
        );

        // Search by SKU
        $responseSku = $this->actingAs($this->sales)->get('/admin/products?search=BETA');
        $responseSku->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.sku', 'SKU-BETA')
        );
    }

    public function test_catalog_can_be_filtered_by_category(): void
    {
        $this->createProductWithInventory('Alpha Laptop', 'SKU-001', $this->laptopCategory, 20000000, 15000000, 5, 0);
        $this->createProductWithInventory('Beta Desktop', 'SKU-002', $this->desktopCategory, 30000000, 25000000, 5, 0);

        $response = $this->actingAs($this->sales)->get('/admin/products?category=laptops');
        $response->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.name', 'Alpha Laptop')
        );
    }

    public function test_catalog_can_be_filtered_by_lifecycle_status(): void
    {
        $this->createProductWithInventory('Published Item', 'SKU-PUB', $this->laptopCategory, 20000000, 15000000, 5, 0, 2, true, false, false);
        $this->createProductWithInventory('Draft Item', 'SKU-DFT', $this->laptopCategory, 20000000, 15000000, 5, 0, 2, false, true, false);
        $this->createProductWithInventory('Archived Item', 'SKU-ARC', $this->laptopCategory, 20000000, 15000000, 5, 0, 2, false, false, true);

        // Filter Published
        $responsePub = $this->actingAs($this->sales)->get('/admin/products?status=published');
        $responsePub->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.name', 'Published Item')
        );

        // Filter Draft
        $responseDft = $this->actingAs($this->sales)->get('/admin/products?status=draft');
        $responseDft->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.name', 'Draft Item')
        );

        // Filter Archived
        $responseArc = $this->actingAs($this->sales)->get('/admin/products?status=archived');
        $responseArc->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.name', 'Archived Item')
        );
    }

    public function test_catalog_can_be_filtered_by_stock_availability(): void
    {
        // In stock: Available = 10 - 2 = 8 > threshold 2
        $this->createProductWithInventory('Plenty Stock', 'SKU-S1', $this->laptopCategory, 20000000, 15000000, 10, 2, 2);

        // Low stock: Available = 3 - 1 = 2 <= threshold 2
        $this->createProductWithInventory('Low Stock Item', 'SKU-S2', $this->laptopCategory, 20000000, 15000000, 3, 1, 2);

        // Out of stock: Available = 5 - 5 = 0
        $this->createProductWithInventory('Out of Stock Item', 'SKU-S3', $this->laptopCategory, 20000000, 15000000, 5, 5, 2);

        // Filter In Stock
        $resIn = $this->actingAs($this->sales)->get('/admin/products?stock=in_stock');
        $resIn->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.name', 'Plenty Stock')
        );

        // Filter Low Stock
        $resLow = $this->actingAs($this->sales)->get('/admin/products?stock=low_stock');
        $resLow->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.name', 'Low Stock Item')
        );

        // Filter Out of Stock
        $resOut = $this->actingAs($this->sales)->get('/admin/products?stock=out_of_stock');
        $resOut->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.name', 'Out of Stock Item')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Pagination & Sorting
    |--------------------------------------------------------------------------
    */

    public function test_catalog_enforces_bounded_pagination_and_sorting(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->createProductWithInventory("Product {$i}", "SKU-{$i}", $this->laptopCategory, 10000000 * $i, 8000000 * $i, 10, 0);
        }

        // Bounded per_page default 15
        $response = $this->actingAs($this->sales)->get('/admin/products?per_page=15');
        $response->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 15)
            ->where('products.total', 20)
            ->where('products.last_page', 2)
        );

        // Sorting by price desc
        $sortRes = $this->actingAs($this->sales)->get('/admin/products?sort=base_price_kobo&order=desc');
        $sortRes->assertInertia(fn (Assert $page) => $page
            ->where('products.data.0.name', 'Product 20')
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Read-Only Inventory Balances Screen (/admin/inventory)
    |--------------------------------------------------------------------------
    */

    public function test_owner_and_sales_can_access_inventory_balances_screen(): void
    {
        $this->createProductWithInventory('Warehouse Monitor', 'MON-001', $this->desktopCategory, 15000000, 10000000, 20, 5, 3);

        $ownerRes = $this->actingAs($this->owner)->get('/admin/inventory');
        $ownerRes->assertStatus(200);
        $ownerRes->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Inventory/Index')
            ->has('inventory.data', 1)
            ->where('inventory.data.0.on_hand', 20)
            ->where('inventory.data.0.reserved', 5)
            ->where('inventory.data.0.available', 15)
            ->where('inventory.data.0.threshold', 3)
            ->where('inventory.data.0.stock_health', 'healthy')
        );

        $salesRes = $this->actingAs($this->sales)->get('/admin/inventory');
        $salesRes->assertStatus(200);
        $salesRes->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Inventory/Index')
            ->has('inventory.data', 1)
        );
    }

    public function test_technician_and_customer_denied_from_inventory_screen(): void
    {
        $techRes = $this->actingAs($this->technician)->get('/admin/inventory');
        $techRes->assertStatus(403);

        $custRes = $this->actingAs($this->customer)->get('/admin/inventory');
        $custRes->assertStatus(403);
    }

    public function test_guest_is_redirected_to_login_when_accessing_inventory_screen(): void
    {
        $guestRes = $this->get('/admin/inventory');
        $guestRes->assertRedirect('/login');
    }

    public function test_inventory_screen_does_not_leak_cost_data_to_anyone(): void
    {
        $this->createProductWithInventory('Secret Cost Item', 'SEC-001', $this->desktopCategory, 15000000, 99999999, 20, 5);

        // Neither sales nor anyone receives cost on inventory balance screen
        $res = $this->actingAs($this->sales)->get('/admin/inventory');
        $content = $res->getContent();

        $this->assertStringNotContainsString('99999999', $content);
        $this->assertStringNotContainsString('cost_price_kobo', $content);
        $this->assertStringNotContainsString('supplier_cost_kobo', $content);
    }

    /*
    |--------------------------------------------------------------------------
    | Data Integrity, Boundary Hardening & Negative Tests (P1 Acceptance)
    |--------------------------------------------------------------------------
    */

    public function test_inconsistent_inventory_record_computes_truthful_available_and_flags_reconciliation_warning(): void
    {
        // Create product with valid DB inventory (to satisfy MariaDB CHECK constraint)
        $this->createProductWithInventory('Inconsistent Stock Item', 'INC-001', $this->laptopCategory, 20000000, 15000000, 10, 2, 2);

        // Simulate corrupted legacy balance in memory upon retrieval: on_hand (2) < reserved (5)
        Inventory::retrieved(function (Inventory $inv) {
            if ($inv->product?->sku === 'INC-001') {
                $inv->setRawAttributes(array_merge($inv->getAttributes(), [
                    'on_hand' => 2,
                    'reserved' => 5,
                ]), true);
            }
        });

        $prodRes = $this->actingAs($this->owner)->get('/admin/products');
        $prodRes->assertStatus(200);
        $prodRes->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.stock.on_hand', 2)
            ->where('products.data.0.stock.reserved', 5)
            ->where('products.data.0.stock.available', -3) // Truthful negative balance, NOT clamped to 0
            ->where('products.data.0.stock.has_reconciliation_warning', true)
            ->where('products.data.0.stock.status', 'out_of_stock')
        );

        $invRes = $this->actingAs($this->owner)->get('/admin/inventory');
        $invRes->assertStatus(200);
        $invRes->assertInertia(fn (Assert $page) => $page
            ->has('inventory.data', 1)
            ->where('inventory.data.0.on_hand', 2)
            ->where('inventory.data.0.reserved', 5)
            ->where('inventory.data.0.available', -3) // Truthful negative balance
            ->where('inventory.data.0.has_reconciliation_warning', true)
            ->where('inventory.data.0.stock_health', 'out_of_stock')
        );
    }

    public function test_missing_inventory_record_is_represented_truthfully_without_exception(): void
    {
        // Product created without an inventory relation
        $product = Product::create([
            'category_id' => $this->laptopCategory->id,
            'name' => 'Untracked Item',
            'slug' => 'untracked-item-' . uniqid(),
            'sku' => 'UNT-001',
            'brand' => 'Dell',
            'model' => 'Latitude',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i5, 8GB',
            'specifications' => ['ram' => '8GB'],
            'base_price_kobo' => 15000000,
            'cost_price_kobo' => 12000000,
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);

        $prodRes = $this->actingAs($this->owner)->get('/admin/products');
        $prodRes->assertStatus(200);
        $prodRes->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.stock.has_inventory', false)
            ->where('products.data.0.stock.on_hand', null)
            ->where('products.data.0.stock.reserved', null)
            ->where('products.data.0.stock.available', null)
            ->where('products.data.0.stock.has_reconciliation_warning', true)
            ->where('products.data.0.stock.status', 'out_of_stock')
        );

        $invRes = $this->actingAs($this->owner)->get('/admin/inventory');
        $invRes->assertStatus(200);
        $invRes->assertInertia(fn (Assert $page) => $page
            ->has('inventory.data', 1)
            ->where('inventory.data.0.has_inventory', false)
            ->where('inventory.data.0.on_hand', null)
            ->where('inventory.data.0.reserved', null)
            ->where('inventory.data.0.available', null)
            ->where('inventory.data.0.has_reconciliation_warning', true)
        );
    }

    public function test_missing_cost_price_produces_null_margin_and_cannot_leak_to_sales(): void
    {
        $product = Product::create([
            'category_id' => $this->laptopCategory->id,
            'name' => 'No Cost Product',
            'slug' => 'no-cost-product-' . uniqid(),
            'sku' => 'NOC-001',
            'brand' => 'Dell',
            'model' => 'Latitude',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i5',
            'specifications' => ['ram' => '8GB'],
            'base_price_kobo' => 20000000,
            'cost_price_kobo' => null, // Missing cost
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);

        Inventory::create([
            'product_id' => $product->id,
            'on_hand' => 5,
            'reserved' => 0,
            'low_stock_threshold' => 2,
        ]);

        // Owner sees null cost and null margin with basis note
        $ownerRes = $this->actingAs($this->owner)->get('/admin/products');
        $ownerRes->assertInertia(fn (Assert $page) => $page
            ->where('products.data.0.cost_price_kobo', null)
            ->where('products.data.0.cost_price_formatted', null)
            ->where('products.data.0.margin_percent', null)
            ->has('products.data.0.margin_basis_note')
        );

        // Sales staff payload strictly omits all cost/margin fields
        $salesRes = $this->actingAs($this->sales)->get('/admin/products');
        $salesRes->assertInertia(fn (Assert $page) => $page
            ->missing('products.data.0.cost_price_kobo')
            ->missing('products.data.0.cost_price_formatted')
            ->missing('products.data.0.margin_percent')
            ->missing('products.data.0.margin_basis_note')
        );
    }

    public function test_search_handles_literal_wildcards_percent_and_underscore_without_broadening(): void
    {
        $this->createProductWithInventory('Dell 50% Special', 'DL-PCT', $this->laptopCategory, 20000000, 15000000, 10, 0);
        $this->createProductWithInventory('Dell Regular Laptop', 'DL-REG', $this->laptopCategory, 20000000, 15000000, 10, 0);
        $this->createProductWithInventory('Dell_Pro Workstation', 'DL-UND', $this->desktopCategory, 25000000, 20000000, 10, 0);

        // Literal '%' search must find only 'Dell 50% Special'
        $pctRes = $this->actingAs($this->sales)->get('/admin/products?search=50%25');
        $pctRes->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.sku', 'DL-PCT')
        );

        // Literal '_' search must find only 'Dell_Pro Workstation'
        $undRes = $this->actingAs($this->sales)->get('/admin/products?search=Dell_Pro');
        $undRes->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.sku', 'DL-UND')
        );
    }

    public function test_query_sanitizes_and_bounds_invalid_parameters_gracefully(): void
    {
        $this->createProductWithInventory('Standard Laptop', 'STD-001', $this->laptopCategory, 20000000, 15000000, 10, 0);

        // Malformed / malicious sort, order, per_page, status, and stock parameters
        $res = $this->actingAs($this->owner)->get(
            '/admin/products?sort=DROP+TABLE&order=SLEEP(10)&per_page=999999&status=invalid&stock=invalid'
        );

        $res->assertStatus(200);
        $res->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('filters.sort', 'created_at')
            ->where('filters.order', 'desc')
            ->where('filters.per_page', 15)
            ->where('filters.status', 'all')
            ->where('filters.stock', 'all')
        );
    }

    public function test_combined_category_and_stock_filters_work_together(): void
    {
        $this->createProductWithInventory('In-Stock Laptop', 'LAP-IN', $this->laptopCategory, 20000000, 15000000, 10, 0, 2);
        $this->createProductWithInventory('Out-Of-Stock Laptop', 'LAP-OUT', $this->laptopCategory, 20000000, 15000000, 0, 0, 2);
        $this->createProductWithInventory('In-Stock Desktop', 'DESK-IN', $this->desktopCategory, 25000000, 20000000, 10, 0, 2);

        $res = $this->actingAs($this->sales)->get('/admin/products?category=laptops&stock=in_stock');

        $res->assertStatus(200);
        $res->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.sku', 'LAP-IN')
        );
    }

    public function test_product_without_optional_relations_does_not_break_catalog_or_inventory(): void
    {
        // Product without primaryImage, without inventory
        Product::create([
            'category_id' => $this->laptopCategory->id,
            'name' => 'Bare Product',
            'slug' => 'bare-product-' . uniqid(),
            'sku' => 'BAR-001',
            'brand' => 'Generic',
            'model' => 'Standard',
            'condition' => 'certified_refurbished',
            'spec_summary' => 'Basic specifications',
            'specifications' => ['specs' => 'none'],
            'base_price_kobo' => 5000000,
            'cost_price_kobo' => null,
            'is_published' => false,
            'is_draft' => true,
            'is_archived' => false,
        ]);

        $prodRes = $this->actingAs($this->owner)->get('/admin/products');
        $prodRes->assertStatus(200);
        $prodRes->assertInertia(fn (Assert $page) => $page
            ->has('products.data', 1)
            ->where('products.data.0.primary_image', null)
            ->where('products.data.0.stock.has_inventory', false)
        );

        $invRes = $this->actingAs($this->owner)->get('/admin/inventory?sort=available&order=desc');
        $invRes->assertStatus(200);
        $invRes->assertInertia(fn (Assert $page) => $page
            ->has('inventory.data', 1)
            ->where('inventory.data.0.has_inventory', false)
            ->where('inventory.data.0.available', null)
        );
    }

    public function test_catalog_renders_primary_image_with_public_storage_url(): void
    {
        $product = Product::create([
            'category_id' => $this->laptopCategory->id,
            'name' => 'Photographed Laptop',
            'slug' => 'photographed-laptop-' . uniqid(),
            'sku' => 'PHT-001',
            'brand' => 'Dell',
            'model' => 'Latitude',
            'condition' => 'brand_new',
            'spec_summary' => '14-inch business laptop',
            'specifications' => ['ram' => '16GB'],
            'base_price_kobo' => 45000000,
            'cost_price_kobo' => 38000000,
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);

        $image = $product->images()->create([
            'image_path' => "products/{$product->id}/primary_test.png",
            'alt_text' => 'Front view photo',
            'display_order' => 1,
            'is_primary' => true,
        ]);

        $response = $this->actingAs($this->owner)->get('/admin/products');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Index')
            ->has('products.data', 1)
            ->where('products.data.0.primary_image.id', $image->id)
            ->where('products.data.0.primary_image.image_path', "products/{$product->id}/primary_test.png")
            ->where('products.data.0.primary_image.url', \Illuminate\Support\Facades\Storage::disk('public')->url("products/{$product->id}/primary_test.png"))
            ->where('products.data.0.primary_image.alt_text', 'Front view photo')
        );
    }
}

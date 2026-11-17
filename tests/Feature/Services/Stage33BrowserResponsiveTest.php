<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\RetailToWorkshopTransfer;
use App\Models\Role;
use App\Models\ServiceJob;
use App\Models\ServiceJobPart;
use App\Models\User;
use App\Models\WorkshopPart;
use App\Support\ReferenceGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class Stage33BrowserResponsiveTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected ServiceJob $job;
    protected WorkshopPart $workshopPart;
    protected Product $product;
    protected Inventory $inventory;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician']);

        $this->owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $this->sales = User::factory()->create(['role_id' => $salesRole->id, 'is_active' => true]);
        $this->technician = User::factory()->create(['role_id' => $techRole->id, 'is_active' => true]);
        $this->customer = User::factory()->create(['is_active' => true]);

        $this->workshopPart = WorkshopPart::create([
            'name' => '15.6 FHD IPS Screen',
            'part_number' => 'WSP-SCR-156-RESP',
            'category' => WorkshopPart::CATEGORY_LAPTOPS,
            'unit_of_measure' => 'piece',
            'on_hand' => 10,
            'allocated' => 2,
            'low_stock_threshold' => 2,
            'cost_price_kobo' => 2800000,
            'selling_price_kobo' => 3500000,
            'movement_version' => 1,
        ]);

        $category = Category::firstOrCreate(['slug' => 'laptops'], [
            'name' => 'Laptops',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'name' => 'Dell Latitude 5400',
            'slug' => 'dell-latitude-5400-' . uniqid(),
            'sku' => 'RET-LAP-DELL-5400',
            'brand' => 'Dell',
            'model' => 'Latitude 5400',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i5, 8GB, 256GB SSD',
            'specifications' => [],
            'category_id' => $category->id,
            'base_price_kobo' => 28000000,
            'cost_price_kobo' => 22000000,
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => false,
        ]);

        $this->inventory = Inventory::create([
            'product_id' => $this->product->id,
            'on_hand' => 6,
            'reserved' => 0,
            'low_stock_threshold' => 2,
        ]);

        $this->job = ServiceJob::create([
            'reference' => ReferenceGenerator::allocateServiceReference(2026),
            'customer_id' => $this->customer->id,
            'customer_name' => 'Awaiting Parts Customer',
            'customer_email' => 'awaiting@example.com',
            'customer_phone' => '08099881122',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'Latitude 5400',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Cracked LCD panel',
            'status' => ServiceJob::STATUS_AWAITING_PARTS,
            'priority' => ServiceJob::PRIORITY_STANDARD,
            'assigned_technician_id' => $this->technician->id,
        ]);

        ServiceJobPart::create([
            'service_job_id' => $this->job->id,
            'stocked_part_id' => null,
            'part_name' => 'OEM 15.6 Screen Panel',
            'spec_compatibility' => '30-pin EDP',
            'quantity_needed' => 1,
            'quantity_allocated' => 0,
            'quantity_received' => 0,
            'quantity_fitted' => 0,
            'quantity_returned' => 0,
            'status' => ServiceJobPart::STATUS_ORDERED,
            'source_type' => ServiceJobPart::SOURCE_SUPPLIER_ORDER,
            'supplier_name' => 'Secret Vendor Wholesaler',
            'supplier_order_reference' => 'PO-SECRET-999',
            'requested_by_id' => $this->technician->id,
            'customer_summary_reason' => 'Replacement screen ordered from vendor',
        ]);
    }

    public function test_workshop_parts_catalog_renders_with_proper_role_props(): void
    {
        // Owner view: has cost prices
        $ownerResp = $this->actingAs($this->owner)->get(route('admin.workshop.parts.index'));
        $ownerResp->assertOk();
        $ownerResp->assertInertia(fn ($page) => $page
            ->component('Admin/Workshop/PartsCatalog')
            ->where('isOwner', true)
            ->where('canManageThresholds', true)
            ->has('parts', 1)
            ->where('parts.0.cost_price_kobo', 2800000)
        );

        // Sales view: cost prices stripped
        $salesResp = $this->actingAs($this->sales)->get(route('admin.workshop.parts.index'));
        $salesResp->assertOk();
        $salesResp->assertInertia(fn ($page) => $page
            ->component('Admin/Workshop/PartsCatalog')
            ->where('isOwner', false)
            ->where('canManageThresholds', false)
            ->has('parts', 1)
            ->missing('parts.0.cost_price_kobo')
        );

        // Technician view: Forbidden
        $techResp = $this->actingAs($this->technician)->get(route('admin.workshop.parts.index'));
        $techResp->assertForbidden();
    }

    public function test_stock_transfers_page_renders_with_proper_role_props(): void
    {
        RetailToWorkshopTransfer::create([
            'reference' => 'TRF-2026-TEST',
            'product_id' => $this->product->id,
            'workshop_part_id' => $this->workshopPart->id,
            'quantity' => 1,
            'status' => RetailToWorkshopTransfer::STATUS_PENDING,
            'initiated_by_id' => $this->sales->id,
            'reason' => 'Test requisition',
        ]);

        // Owner view
        $ownerResp = $this->actingAs($this->owner)->get(route('admin.workshop.transfers.index'));
        $ownerResp->assertOk();
        $ownerResp->assertInertia(fn ($page) => $page
            ->component('Admin/Workshop/StockTransfers')
            ->where('isOwner', true)
            ->has('transfers')
            ->has('products')
            ->has('workshopParts')
        );

        // Sales view
        $salesResp = $this->actingAs($this->sales)->get(route('admin.workshop.transfers.index'));
        $salesResp->assertOk();
        $salesResp->assertInertia(fn ($page) => $page
            ->component('Admin/Workshop/StockTransfers')
            ->where('isOwner', false)
            ->has('transfers')
        );

        // Technician view: Forbidden
        $techResp = $this->actingAs($this->technician)->get(route('admin.workshop.transfers.index'));
        $techResp->assertForbidden();
    }

    public function test_public_service_tracking_displays_awaiting_parts_and_masks_internal_details_per_pol_3_3_03(): void
    {
        $response = $this->withSession(["service_verified_{$this->job->reference}" => true])
            ->get(route('services.show', ['reference' => $this->job->reference]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Services/Track')
            ->where('verifiedJob.reference', $this->job->reference)
            ->where('verifiedJob.status', ServiceJob::STATUS_AWAITING_PARTS)
        );

        // Verify HTML does NOT leak supplier names, procurement costs, or PO references
        $content = $response->getContent();
        $this->assertStringNotContainsString('Secret Vendor Wholesaler', $content);
        $this->assertStringNotContainsString('PO-SECRET-999', $content);
        $this->assertStringNotContainsString('cost_price_kobo', $content);
    }

    public function test_modular_css_tokens_and_components_exist(): void
    {
        $cssFile = resource_path('css/components/workshop_parts.css');
        $this->assertFileExists($cssFile);

        $cssContent = File::get($cssFile);
        $this->assertStringContainsString('--color-navy', $cssContent);
        $this->assertStringContainsString('--color-blue', $cssContent);
        $this->assertStringContainsString('--color-cyan', $cssContent);
        $this->assertStringContainsString('--touch-target-min', $cssContent);
        $this->assertStringContainsString('.workshop-container', $cssContent);
        $this->assertStringContainsString('.workshop-table', $cssContent);
        $this->assertStringContainsString('.part-badge', $cssContent);

        // Verify inclusion in app.css
        $appCss = File::get(resource_path('css/app.css'));
        $this->assertStringContainsString('@import "./components/workshop_parts.css";', $appCss);

        // Verify services.css contains status-pill-awaiting_parts
        $servicesCss = File::get(resource_path('css/pages/services.css'));
        $this->assertStringContainsString('.status-pill-awaiting_parts', $servicesCss);
    }
}

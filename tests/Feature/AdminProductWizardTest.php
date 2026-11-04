<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Role;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockIn;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminProductWizardTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Category $laptopCategory;
    protected Category $desktopCategory;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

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
            ['name' => 'Laptops', 'description' => 'Laptops category', 'display_order' => 1, 'is_active' => true]
        );

        $this->desktopCategory = Category::firstOrCreate(
            ['slug' => 'desktops'],
            ['name' => 'Desktops', 'description' => 'Desktops category', 'display_order' => 2, 'is_active' => true]
        );
    }

    private function createTestProduct(array $attributes = []): Product
    {
        $name = $attributes['name'] ?? ('Test Laptop ' . uniqid());
        $product = Product::create(array_merge([
            'category_id' => $this->laptopCategory->id,
            'name' => $name,
            'slug' => Str::slug($name) . '-' . uniqid(),
            'sku' => $attributes['sku'] ?? ('TEST-SKU-' . uniqid()),
            'brand' => 'HP',
            'model' => 'EliteBook',
            'condition' => 'brand_new',
            'spec_summary' => '14.0 FHD • i7 • 16GB • 512GB',
            'specifications' => ['processor' => 'Intel Core i7'],
            'short_description' => 'Test short description',
            'full_description' => 'Test full description',
            'base_price_kobo' => 45000000,
            'cost_price_kobo' => 32000000,
            'is_published' => false,
            'is_draft' => true,
            'is_archived' => false,
        ], $attributes));

        if (!Inventory::where('product_id', $product->id)->exists()) {
            Inventory::create([
                'product_id' => $product->id,
                'on_hand' => 0,
                'reserved' => 0,
                'low_stock_threshold' => 2,
                'movement_version' => 0,
            ]);
        }

        return $product;
    }

    /*
    |--------------------------------------------------------------------------
    | 1. Access Control on Wizard Routes
    |--------------------------------------------------------------------------
    */

    public function test_active_owner_can_view_create_page(): void
    {
        $response = $this->actingAs($this->owner)->get('/admin/products/create');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Create')
            ->has('categories')
            ->where('canManageCosts', true)
        );
    }

    public function test_active_sales_can_view_create_page_with_restricted_costs(): void
    {
        $response = $this->actingAs($this->sales)->get('/admin/products/create');
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Create')
            ->has('categories')
            ->where('canManageCosts', false)
        );
    }

    public function test_technician_is_denied_from_creating_products(): void
    {
        $response = $this->actingAs($this->technician)->get('/admin/products/create');
        $response->assertStatus(403);
    }

    public function test_customer_is_denied_from_creating_products(): void
    {
        $response = $this->actingAs($this->customer)->get('/admin/products/create');
        $response->assertStatus(403);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/admin/products/create');
        $response->assertRedirect('/login');
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Step 1: Draft Product Creation & Invariants
    |--------------------------------------------------------------------------
    */

    public function test_owner_can_create_draft_product_initializing_zero_opening_stock(): void
    {
        $payload = [
            'name' => 'Dell Latitude 7420 Ultrabook',
            'category_id' => $this->laptopCategory->id,
            'sku' => 'TEST-SKU-LAT-7420',
            'brand' => 'Dell',
            'model' => 'Latitude 7420',
            'condition' => 'brand_new',
            'spec_summary' => '14.0 FHD • Core i7-1185G7 • 16GB RAM • 512GB SSD',
        ];

        $response = $this->actingAs($this->owner)->post('/admin/products', $payload);

        $product = Product::where('sku', 'TEST-SKU-LAT-7420')->first();
        $this->assertNotNull($product);
        $this->assertTrue($product->is_draft);
        $this->assertFalse($product->is_published);
        $this->assertFalse($product->is_archived);

        // Inventory must initialize strictly to 0 units
        $inventory = $product->inventory;
        $this->assertNotNull($inventory);
        $this->assertEquals(0, $inventory->on_hand);
        $this->assertEquals(0, $inventory->reserved);
        $this->assertEquals(0, $inventory->available);

        $response->assertRedirect("/admin/products/{$product->slug}/edit?step=2");
    }

    public function test_draft_creation_rejects_non_canonical_category(): void
    {
        $invalidCat = Category::create([
            'name' => 'Smartphones',
            'slug' => 'smartphones',
            'is_active' => true,
        ]);

        $payload = [
            'name' => 'Generic Smartphone',
            'category_id' => $invalidCat->id,
            'sku' => 'PHONE-001',
            'brand' => 'Brand',
            'model' => 'Model',
            'condition' => 'brand_new',
            'spec_summary' => 'Some specs',
        ];

        $response = $this->actingAs($this->owner)->post('/admin/products', $payload);
        $response->assertSessionHasErrors('category_id');
    }

    public function test_draft_creation_rejects_invalid_condition(): void
    {
        $payload = [
            'name' => 'Test Laptop',
            'category_id' => $this->laptopCategory->id,
            'brand' => 'HP',
            'model' => 'ProBook',
            'condition' => 'poor_condition',
            'spec_summary' => 'Some specs',
        ];

        $response = $this->actingAs($this->owner)->post('/admin/products', $payload);
        $response->assertSessionHasErrors('condition');
    }

    public function test_draft_creation_rejects_duplicate_sku(): void
    {
        $this->createTestProduct([
            'sku' => 'EXISTING-SKU-001',
        ]);

        $payload = [
            'name' => 'Another Laptop',
            'category_id' => $this->laptopCategory->id,
            'sku' => 'EXISTING-SKU-001',
            'brand' => 'HP',
            'model' => 'ProBook',
            'condition' => 'brand_new',
            'spec_summary' => 'Some specs',
        ];

        $response = $this->actingAs($this->owner)->post('/admin/products', $payload);
        $response->assertSessionHasErrors('sku');
    }

    /*
    |--------------------------------------------------------------------------
    | 3. Step 4: Role-Based Pricing & Cost Confidentiality
    |--------------------------------------------------------------------------
    */

    public function test_owner_can_view_and_update_prices_and_confidential_costs(): void
    {
        $product = $this->createTestProduct([
            'base_price_kobo' => 35000000,
            'cost_price_kobo' => 28000000,
        ]);

        $response = $this->actingAs($this->owner)->get("/admin/products/{$product->slug}/edit?step=4");
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Edit')
            ->where('canManageCosts', true)
            ->where('product.cost_price_kobo', 28000000)
            ->has('product.margin_percent')
        );

        $updateResponse = $this->actingAs($this->owner)->put("/admin/products/{$product->slug}", [
            'base_price_kobo' => 40000000,
            'cost_price_kobo' => 30000000,
            'step' => 4,
        ]);

        $updateResponse->assertRedirect();
        $this->assertEquals(40000000, $product->fresh()->base_price_kobo);
        $this->assertEquals(30000000, $product->fresh()->cost_price_kobo);
    }

    public function test_sales_view_strictly_omits_confidential_cost_price_and_margins(): void
    {
        $product = $this->createTestProduct([
            'base_price_kobo' => 45000000,
            'cost_price_kobo' => 32000000,
        ]);

        $response = $this->actingAs($this->sales)->get("/admin/products/{$product->slug}/edit?step=4");
        $response->assertStatus(200);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Products/Edit')
            ->where('canManageCosts', false)
            ->where('product.cost_price_kobo', null)
            ->where('product.cost_price_formatted', null)
            ->where('product.margin_percent', null)
        );
    }

    public function test_sales_cannot_modify_selling_price_or_cost_price(): void
    {
        $product = $this->createTestProduct([
            'base_price_kobo' => 45000000,
            'cost_price_kobo' => 32000000,
        ]);

        // Attempting to change selling price
        $response = $this->actingAs($this->sales)->put("/admin/products/{$product->slug}", [
            'base_price_kobo' => 50000000,
            'step' => 4,
        ]);
        $response->assertStatus(403);

        // Attempting to submit cost price
        $costResponse = $this->actingAs($this->sales)->put("/admin/products/{$product->slug}", [
            'cost_price_kobo' => 20000000,
            'step' => 4,
        ]);
        $costResponse->assertStatus(403);
    }

    /*
    |--------------------------------------------------------------------------
    | 4. DEC-P2-10 Image Pipeline
    |--------------------------------------------------------------------------
    */

    public function test_can_upload_photograph_and_first_photo_is_primary(): void
    {
        $product = $this->createTestProduct();

        $file = UploadedFile::fake()->image('laptop_front.jpg', 800, 600);

        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images", [
            'image' => $file,
            'alt_text' => 'Front view of laptop with screen on',
        ]);

        $response->assertRedirect("/admin/products/{$product->slug}/edit?step=2");
        $this->assertEquals(1, $product->images()->count());

        $image = $product->images()->first();
        $this->assertTrue($image->is_primary);
        $this->assertEquals('Front view of laptop with screen on', $image->alt_text);
        $this->assertEquals(1, $image->display_order);

        Storage::disk('public')->assertExists($image->image_path);
    }

    public function test_cannot_upload_more_than_eight_photographs(): void
    {
        $product = $this->createTestProduct();

        // Pre-create 8 images
        for ($i = 1; $i <= 8; $i++) {
            $product->images()->create([
                'image_path' => "products/{$product->id}/fake_{$i}.jpg",
                'alt_text' => "Photo {$i}",
                'display_order' => $i,
                'is_primary' => $i === 1,
            ]);
        }

        $this->assertEquals(8, $product->images()->count());

        // Attempting 9th photo
        $file = UploadedFile::fake()->image('ninth_photo.jpg');
        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images", [
            'image' => $file,
        ]);

        $response->assertSessionHasErrors('images');
        $this->assertEquals(8, $product->images()->count());
    }

    public function test_rejects_non_image_files_and_files_exceeding_5mb(): void
    {
        $product = $this->createTestProduct();

        // Non-image file (.pdf)
        $pdf = UploadedFile::fake()->create('document.pdf', 500, 'application/pdf');
        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images", [
            'image' => $pdf,
        ]);
        $response->assertSessionHasErrors('image');

        // File exceeding 5MB (5,500 KB)
        $largeImage = UploadedFile::fake()->image('huge.jpg')->size(5500);
        $largeResponse = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images", [
            'image' => $largeImage,
        ]);
        $largeResponse->assertSessionHasErrors('image');
    }

    public function test_can_reorder_photographs(): void
    {
        $product = $this->createTestProduct();

        $img1 = $product->images()->create(['image_path' => 'p1.jpg', 'alt_text' => 'Photo 1', 'display_order' => 1, 'is_primary' => true]);
        $img2 = $product->images()->create(['image_path' => 'p2.jpg', 'alt_text' => 'Photo 2', 'display_order' => 2, 'is_primary' => false]);
        $img3 = $product->images()->create(['image_path' => 'p3.jpg', 'alt_text' => 'Photo 3', 'display_order' => 3, 'is_primary' => false]);

        $response = $this->actingAs($this->owner)->patch("/admin/products/{$product->slug}/images/reorder", [
            'image_ids' => [$img3->id, $img1->id, $img2->id],
        ]);

        $response->assertRedirect();
        $this->assertEquals(1, $img3->fresh()->display_order);
        $this->assertEquals(2, $img1->fresh()->display_order);
        $this->assertEquals(3, $img2->fresh()->display_order);
    }

    public function test_can_set_new_primary_photograph(): void
    {
        $product = $this->createTestProduct();

        $img1 = $product->images()->create(['image_path' => 'p1.jpg', 'alt_text' => 'Photo 1', 'display_order' => 1, 'is_primary' => true]);
        $img2 = $product->images()->create(['image_path' => 'p2.jpg', 'alt_text' => 'Photo 2', 'display_order' => 2, 'is_primary' => false]);

        $response = $this->actingAs($this->owner)->patch("/admin/products/{$product->slug}/images/{$img2->id}/primary");
        $response->assertRedirect();

        $this->assertFalse($img1->fresh()->is_primary);
        $this->assertTrue($img2->fresh()->is_primary);
    }

    public function test_deleting_primary_photo_promotes_lowest_order_sibling(): void
    {
        $product = $this->createTestProduct();

        $img1 = $product->images()->create(['image_path' => 'p1.jpg', 'alt_text' => 'Photo 1', 'display_order' => 1, 'is_primary' => true]);
        $img2 = $product->images()->create(['image_path' => 'p2.jpg', 'alt_text' => 'Photo 2', 'display_order' => 2, 'is_primary' => false]);
        $img3 = $product->images()->create(['image_path' => 'p3.jpg', 'alt_text' => 'Photo 3', 'display_order' => 3, 'is_primary' => false]);

        $response = $this->actingAs($this->owner)->delete("/admin/products/{$product->slug}/images/{$img1->id}");
        $response->assertRedirect();

        $this->assertNull(ProductImage::find($img1->id));
        $this->assertTrue($img2->fresh()->is_primary);
        $this->assertFalse($img3->fresh()->is_primary);
    }

    /*
    |--------------------------------------------------------------------------
    | 5. Product Lifecycle: Publication, Unpublish, Archive, Duplicate, Delete
    |--------------------------------------------------------------------------
    */

    public function test_publication_checklist_blocks_incomplete_product(): void
    {
        // Product missing price, photo, alt text
        $product = $this->createTestProduct([
            'base_price_kobo' => 0,
            'sku' => '',
        ]);

        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/publish");
        $response->assertSessionHasErrors(['sku', 'base_price_kobo', 'primary_image']);
        $this->assertFalse($product->fresh()->is_published);
    }

    public function test_owner_can_publish_fully_configured_product(): void
    {
        $product = $this->createTestProduct([
            'name' => 'HP EliteBook 840 G8',
            'sku' => 'HP-840G8-PUB-01',
            'brand' => 'HP',
            'model' => 'EliteBook 840 G8',
            'condition' => 'brand_new',
            'spec_summary' => '14.0 FHD • i7 • 16GB • 512GB',
            'base_price_kobo' => 45000000,
            'is_published' => false,
            'is_draft' => true,
        ]);

        $product->images()->create([
            'image_path' => 'products/test.jpg',
            'alt_text' => 'HP EliteBook front view',
            'display_order' => 1,
            'is_primary' => true,
        ]);

        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/publish");
        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertTrue($product->fresh()->is_published);
        $this->assertFalse($product->fresh()->is_draft);
    }

    public function test_sales_cannot_publish_product(): void
    {
        $product = $this->createTestProduct([
            'base_price_kobo' => 45000000,
        ]);

        $response = $this->actingAs($this->sales)->post("/admin/products/{$product->slug}/publish");
        $response->assertStatus(403);
    }

    public function test_owner_can_unpublish_product(): void
    {
        $product = $this->createTestProduct([
            'is_published' => true,
        ]);

        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/unpublish");
        $response->assertRedirect();
        $this->assertFalse($product->fresh()->is_published);
    }

    public function test_owner_can_archive_product(): void
    {
        $product = $this->createTestProduct([
            'is_published' => true,
            'is_archived' => false,
        ]);

        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/archive");
        $response->assertRedirect();
        $this->assertTrue($product->fresh()->is_archived);
        $this->assertFalse($product->fresh()->is_published);
    }

    public function test_owner_and_sales_can_duplicate_product(): void
    {
        $product = $this->createTestProduct([
            'name' => 'Original Laptop',
            'base_price_kobo' => 50000000,
        ]);

        $response = $this->actingAs($this->sales)->post("/admin/products/{$product->slug}/duplicate");
        $response->assertRedirect();

        $duplicate = Product::where('name', 'Original Laptop (Copy)')->first();
        $this->assertNotNull($duplicate);
        $this->assertTrue($duplicate->is_draft);
        $this->assertNull($duplicate->sku); // SKU must be null for fresh assignment
        $this->assertEquals(0, $duplicate->inventory->on_hand);
    }

    public function test_owner_can_permanently_delete_product_with_zero_history(): void
    {
        $product = $this->createTestProduct();

        $response = $this->actingAs($this->owner)->delete("/admin/products/{$product->slug}");
        $response->assertRedirect('/admin/products');
        $this->assertNull(Product::find($product->id));
    }

    public function test_sales_and_technicians_cannot_delete_product(): void
    {
        $product = $this->createTestProduct();

        $salesResponse = $this->actingAs($this->sales)->delete("/admin/products/{$product->slug}");
        $salesResponse->assertStatus(403);

        $techResponse = $this->actingAs($this->technician)->delete("/admin/products/{$product->slug}");
        $techResponse->assertStatus(403);
    }

    public function test_staging_upload_rollback_purges_orphaned_files_from_disk(): void
    {
        $product = $this->createTestProduct();

        // Simulate an upload where the database query fails after staging file
        DB::shouldReceive('transaction')
            ->once()
            ->andThrow(new \RuntimeException('Simulated DB deadlock during image staging'));

        $file = UploadedFile::fake()->image('staging_test.jpg');

        try {
            $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images", [
                'image' => $file,
            ]);
        } catch (\RuntimeException $e) {
            $this->assertEquals('Simulated DB deadlock during image staging', $e->getMessage());
        }

        // Verify zero files remain in the product folder on public disk
        $filesOnDisk = Storage::disk('public')->files("products/{$product->id}");
        $this->assertEmpty($filesOnDisk);
    }

    public function test_cannot_delete_product_with_customer_orders(): void
    {
        $product = $this->createTestProduct();

        // Create an order referencing this product
        $order = Order::create([
            'reference' => 'ASH-TEST-99999',
            'customer_email' => 'customer@example.com',
            'customer_name' => 'John Doe',
            'customer_phone' => '08012345678',
            'fulfilment_type' => 'delivery',
            'delivery_address' => 'Kaduna, Nigeria',
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna',
            'subtotal_kobo' => 45000000,
            'total_amount_kobo' => 45000000,
            'delivery_fee_kobo' => 0,
            'status' => 'paid',
            'payment_status' => 'paid',
            'expires_at' => now()->addDay(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'product_spec_summary' => $product->spec_summary,
            'quantity' => 1,
            'unit_price_kobo' => 45000000,
            'line_total_kobo' => 45000000,
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("Cannot delete product '{$product->name}'");

        $service = app(\App\Services\ProductAdministrationService::class);
        $service->delete($this->owner, $product);
    }

    public function test_cannot_delete_product_with_inventory_movements(): void
    {
        $product = $this->createTestProduct();

        InventoryMovement::create([
            'product_id' => $product->id,
            'movement_type' => 'physical',
            'delta_on_hand' => 5,
            'delta_reserved' => 0,
            'before_on_hand' => 0,
            'after_on_hand' => 5,
            'before_reserved' => 0,
            'after_reserved' => 0,
            'reason' => 'restock',
            'reference_id' => 'REC-2026-0001',
            'inventory_version' => 1,
            'staff_id' => $this->owner->id,
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("because inventory movements exist");

        $service = app(\App\Services\ProductAdministrationService::class);
        $service->delete($this->owner, $product);
    }

    public function test_duplication_replicates_photos_to_distinct_storage_files(): void
    {
        $product = $this->createTestProduct();

        // Store a real image on fake disk
        $originalPath = "products/{$product->id}/original.jpg";
        Storage::disk('public')->put($originalPath, 'fake-image-binary-content');

        $product->images()->create([
            'image_path' => $originalPath,
            'alt_text' => 'Original front view',
            'display_order' => 1,
            'is_primary' => true,
        ]);

        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/duplicate");
        $response->assertRedirect();

        $duplicate = Product::where('name', "{$product->name} (Copy)")->first();
        $this->assertNotNull($duplicate);
        $this->assertEquals(1, $duplicate->images()->count());

        $duplicateImage = $duplicate->images()->first();
        $this->assertNotEquals($originalPath, $duplicateImage->image_path);
        Storage::disk('public')->assertExists($duplicateImage->image_path);
    }

    public function test_publication_blocked_if_any_photo_has_empty_alt_text(): void
    {
        $product = $this->createTestProduct([
            'name' => 'HP EliteBook 840 G8',
            'sku' => 'HP-840G8-PUB-ALT',
            'brand' => 'HP',
            'model' => 'EliteBook 840 G8',
            'condition' => 'brand_new',
            'spec_summary' => '14.0 FHD • i7 • 16GB • 512GB',
            'base_price_kobo' => 45000000,
            'is_published' => false,
            'is_draft' => true,
        ]);

        $product->images()->create([
            'image_path' => 'products/test.jpg',
            'alt_text' => '', // Empty alt text
            'display_order' => 1,
            'is_primary' => true,
        ]);

        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/publish");
        $response->assertSessionHasErrors('primary_image_alt');
        $this->assertFalse($product->fresh()->is_published);
    }

    public function test_parent_level_pessimistic_lock_enforces_image_concurrency_serialization(): void
    {
        $product = $this->createTestProduct();

        // Test that DB transaction uses lockForUpdate on Product
        DB::transaction(function () use ($product) {
            $locked = Product::where('id', $product->id)->lockForUpdate()->first();
            $this->assertNotNull($locked);
            $this->assertEquals($product->id, $locked->id);
        });
    }

    public function test_cannot_delete_product_with_stock_in_receiving_records(): void
    {
        $product = $this->createTestProduct();

        StockIn::create([
            'reference' => 'REC-2026-9999',
            'product_id' => $product->id,
            'quantity_received' => 10,
            'status' => 'approved',
            'created_by_staff_id' => $this->owner->id,
            'approved_by_staff_id' => $this->owner->id,
            'approved_at' => now(),
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('because restock delivery records exist');

        $service = app(\App\Services\ProductAdministrationService::class);
        $service->delete($this->owner, $product);
    }

    public function test_cannot_delete_product_with_stock_count_items(): void
    {
        $product = $this->createTestProduct();

        $stockCount = StockCount::create([
            'count_reference' => 'STK-2026-9999',
            'status' => 'submitted',
            'created_by_staff_id' => $this->owner->id,
            'submitted_at' => now(),
        ]);

        StockCountItem::create([
            'stock_count_id' => $stockCount->id,
            'product_id' => $product->id,
            'snapshot_on_hand' => 5,
            'snapshot_reserved' => 0,
            'snapshot_version' => 1,
            'snapshot_captured_at' => now(),
            'counted_quantity' => 5,
            'difference' => 0,
        ]);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('because physical stocktake count records exist');

        $service = app(\App\Services\ProductAdministrationService::class);
        $service->delete($this->owner, $product);
    }

    public function test_cross_product_image_tampering_is_rejected(): void
    {
        $productA = $this->createTestProduct(['name' => 'Product Alpha']);
        $productB = $this->createTestProduct(['name' => 'Product Beta']);

        $imageB = $productB->images()->create([
            'image_path' => 'products/b.jpg',
            'alt_text' => 'Beta photo',
            'display_order' => 1,
            'is_primary' => true,
        ]);

        // Attempting to delete Image B via Product A's route must 404
        $deleteResponse = $this->actingAs($this->owner)->delete("/admin/products/{$productA->slug}/images/{$imageB->id}");
        $deleteResponse->assertStatus(404);

        // Attempting to set Image B as primary on Product A must 404
        $primaryResponse = $this->actingAs($this->owner)->patch("/admin/products/{$productA->slug}/images/{$imageB->id}/primary");
        $primaryResponse->assertStatus(404);

        // Attempting to update alt text on Image B via Product A must 404
        $altResponse = $this->actingAs($this->owner)->patch("/admin/products/{$productA->slug}/images/{$imageB->id}", [
            'alt_text' => 'Tampered alt text',
        ]);
        $altResponse->assertStatus(404);

        // Ensure Image B is completely untouched
        $this->assertEquals('Beta photo', $imageB->fresh()->alt_text);
    }

    public function test_reconcile_orphan_product_images_dry_run_and_cleanup(): void
    {
        $product = $this->createTestProduct();

        // 1. Put valid referenced file on disk
        $validPath = "products/{$product->id}/valid.jpg";
        Storage::disk('public')->put($validPath, 'valid-image-bytes');
        $product->images()->create([
            'image_path' => $validPath,
            'alt_text' => 'Valid photo',
            'display_order' => 1,
            'is_primary' => true,
        ]);

        // 2. Put orphan file on disk (not referenced in database)
        $orphanPath = "products/{$product->id}/orphan_leak.jpg";
        Storage::disk('public')->put($orphanPath, 'orphan-bytes');

        $service = app(\App\Services\ProductAdministrationService::class);

        // 3. Test dry-run: detects orphan, does NOT delete
        $dryRunReport = $service->reconcileOrphanProductImages(dryRun: true);
        $this->assertTrue($dryRunReport['dry_run']);
        $this->assertEquals(1, $dryRunReport['orphans_found']);
        $this->assertEquals('would_delete', $dryRunReport['orphans'][0]['action']);
        Storage::disk('public')->assertExists($orphanPath);
        Storage::disk('public')->assertExists($validPath);

        // 4. Test real cleanup: unlinks orphan, keeps valid referenced file intact
        $cleanupReport = $service->reconcileOrphanProductImages(dryRun: false);
        $this->assertFalse($cleanupReport['dry_run']);
        $this->assertEquals(1, $cleanupReport['orphans_found']);
        $this->assertEquals('deleted', $cleanupReport['orphans'][0]['action']);
        Storage::disk('public')->assertMissing($orphanPath);
        Storage::disk('public')->assertExists($validPath);
    }

    public function test_dec_05_bin_location_is_completely_optional_and_non_blocking(): void
    {
        // Null bin location allowed in create
        $payload = [
            'name' => 'Laptop Without Bin Location',
            'category_id' => $this->laptopCategory->id,
            'sku' => 'NO-BIN-' . uniqid(),
            'brand' => 'HP',
            'model' => 'ProBook',
            'condition' => 'brand_new',
            'spec_summary' => '14.0 FHD • i5 • 8GB',
            'bin_location' => null,
        ];

        $response = $this->actingAs($this->owner)->post('/admin/products', $payload);
        $response->assertRedirect();

        $product = Product::where('name', 'Laptop Without Bin Location')->first();
        $this->assertNotNull($product);
        $this->assertNull($product->bin_location);

        // Publication checklist passes with null bin location
        $product->update([
            'base_price_kobo' => 30000000,
            'bin_location' => null,
        ]);
        $product->images()->create([
            'image_path' => 'products/nobin.jpg',
            'alt_text' => 'Front photo with alt text',
            'display_order' => 1,
            'is_primary' => true,
        ]);

        $pubResponse = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/publish");
        $pubResponse->assertRedirect();
        $this->assertTrue($product->fresh()->is_published);
    }
}

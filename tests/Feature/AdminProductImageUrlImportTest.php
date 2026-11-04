<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Role;
use App\Models\User;
use App\Services\SafeRemoteImageFetcherService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminProductImageUrlImportTest extends TestCase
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
        Storage::fake('public');
        SafeRemoteImageFetcherService::resetFake();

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
            [
                'name' => 'Laptops',
                'description' => 'Business and workstation laptops',
                'display_order' => 1,
                'is_active' => true,
            ]
        );
    }

    protected function tearDown(): void
    {
        SafeRemoteImageFetcherService::resetFake();
        parent::tearDown();
    }

    /**
     * Helper to create a draft product with zero initial stock.
     */
    protected function createDraftProduct(string $name = 'Enterprise ThinkPad P1'): Product
    {
        $product = Product::create([
            'name' => $name,
            'slug' => 'enterprise-thinkpad-p1-' . uniqid(),
            'category_id' => $this->category->id,
            'sku' => 'SKU-' . strtoupper(uniqid()),
            'brand' => 'Lenovo',
            'model' => 'ThinkPad P1 Gen 5',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i7 • 32GB RAM • 1TB SSD',
            'specifications' => ['Processor' => 'Intel Core i7-12700H', 'RAM' => '32GB DDR5'],
            'base_price_kobo' => 85000000,
            'cost_price_kobo' => 65000000,
            'is_draft' => true,
            'is_published' => false,
            'is_archived' => false,
        ]);

        Inventory::create([
            'product_id' => $product->id,
            'inventory_version' => 1,
            'on_hand' => 0,
            'reserved' => 0,
            'available' => 0,
            'low_stock_threshold' => 2,
        ]);

        return $product;
    }

    /**
     * Helper to create a real temporary 1x1 PNG file.
     */
    protected function createTempPng(): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'test_png_');
        file_put_contents(
            $temp,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==')
        );
        return $temp;
    }

    public function test_owner_can_import_photograph_from_valid_url(): void
    {
        $product = $this->createDraftProduct();

        SafeRemoteImageFetcherService::fake(function (string $url) {
            $temp = $this->createTempPng();
            return [
                'temp_path' => $temp,
                'mime_type' => 'image/png',
                'extension' => 'png',
                'size_bytes' => filesize($temp),
                'width' => 1,
                'height' => 1,
            ];
        });

        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://example.com/images/thinkpad-p1.png',
        ]);

        $response->assertRedirect("/admin/products/{$product->slug}/edit?step=2");
        $response->assertSessionHas('success', 'Photograph successfully imported from URL.');

        $this->assertDatabaseCount('product_images', 1);

        /** @var ProductImage $image */
        $image = ProductImage::first();
        $this->assertSame($product->id, $image->product_id);
        $this->assertTrue($image->is_primary);
        $this->assertSame(1, $image->display_order);
        $this->assertSame('', $image->alt_text);

        // Verify physical file was persisted into public storage
        Storage::disk('public')->assertExists($image->image_path);

        // Verify audit log entry
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->owner->id,
            'action' => 'product_image.imported',
            'auditable_type' => Product::class,
            'auditable_id' => $product->id,
        ]);
    }

    public function test_sales_can_import_photograph_from_valid_url(): void
    {
        $product = $this->createDraftProduct();

        SafeRemoteImageFetcherService::fake(function (string $url) {
            $temp = $this->createTempPng();
            return [
                'temp_path' => $temp,
                'mime_type' => 'image/png',
                'extension' => 'png',
                'size_bytes' => filesize($temp),
                'width' => 1,
                'height' => 1,
            ];
        });

        $response = $this->actingAs($this->sales)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://cdn.example.com/products/workstation.png',
        ]);

        $response->assertRedirect("/admin/products/{$product->slug}/edit?step=2");
        $this->assertDatabaseCount('product_images', 1);
    }

    public function test_technician_is_denied_from_importing_images(): void
    {
        $product = $this->createDraftProduct();

        $response = $this->actingAs($this->technician)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://example.com/photo.png',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_customer_is_denied_from_importing_images(): void
    {
        $product = $this->createDraftProduct();

        $response = $this->actingAs($this->customer)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://example.com/photo.png',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $product = $this->createDraftProduct();

        $response = $this->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://example.com/photo.png',
        ]);

        $response->assertRedirect('/login');
        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_subsequent_imported_images_have_false_primary_and_incremented_order(): void
    {
        $product = $this->createDraftProduct();

        SafeRemoteImageFetcherService::fake(function (string $url) {
            $temp = $this->createTempPng();
            return [
                'temp_path' => $temp,
                'mime_type' => 'image/png',
                'extension' => 'png',
                'size_bytes' => filesize($temp),
                'width' => 1,
                'height' => 1,
            ];
        });

        // First import -> primary
        $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://example.com/first.png',
        ]);

        // Second import -> secondary
        $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://example.com/second.png',
        ]);

        $images = $product->fresh()->images()->orderBy('display_order')->get();
        $this->assertCount(2, $images);

        $this->assertTrue($images[0]->is_primary);
        $this->assertSame(1, $images[0]->display_order);

        $this->assertFalse($images[1]->is_primary);
        $this->assertSame(2, $images[1]->display_order);
    }

    public function test_shared_eight_image_quota_enforced_across_device_upload_and_url_import(): void
    {
        $product = $this->createDraftProduct();

        // Seed 7 existing images
        for ($i = 1; $i <= 7; $i++) {
            $product->images()->create([
                'image_path' => "products/{$product->id}/mock_photo_{$i}.png",
                'alt_text' => "Mock photo {$i}",
                'display_order' => $i,
                'is_primary' => ($i === 1),
            ]);
        }

        $this->assertSame(7, $product->images()->count());

        SafeRemoteImageFetcherService::fake(function (string $url) {
            $temp = $this->createTempPng();
            return [
                'temp_path' => $temp,
                'mime_type' => 'image/png',
                'extension' => 'png',
                'size_bytes' => filesize($temp),
                'width' => 1,
                'height' => 1,
            ];
        });

        // 8th image import succeeds
        $resp8 = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://example.com/eighth_image.png',
        ]);
        $resp8->assertRedirect("/admin/products/{$product->slug}/edit?step=2");
        $this->assertSame(8, $product->fresh()->images()->count());

        // 9th image import MUST fail with validation exception
        $resp9 = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://example.com/ninth_image.png',
        ]);
        $resp9->assertSessionHasErrors('url');

        // Total count strictly stays at 8
        $this->assertSame(8, $product->fresh()->images()->count());
    }

    public function test_rejects_non_https_url_in_form_request(): void
    {
        $product = $this->createDraftProduct();

        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'http://insecure-site.com/image.png',
        ]);

        $response->assertSessionHasErrors('url');
        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_rejects_empty_url_in_form_request(): void
    {
        $product = $this->createDraftProduct();

        $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => '',
        ]);

        $response->assertSessionHasErrors('url');
        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_rejects_private_and_loopback_destinations_via_service(): void
    {
        $product = $this->createDraftProduct();

        // Testing direct SSRF payloads without fake handler
        $ssrfUrls = [
            'https://127.0.0.1/evil.png',
            'https://10.0.0.1/internal.png',
            'https://169.254.169.254/metadata.png',
        ];

        foreach ($ssrfUrls as $badUrl) {
            $response = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
                'url' => $badUrl,
            ]);

            $response->assertSessionHasErrors('url');
        }

        $this->assertDatabaseCount('product_images', 0);
    }

    public function test_transaction_rollback_cleans_up_staged_file_from_disk(): void
    {
        $product = $this->createDraftProduct();

        SafeRemoteImageFetcherService::fake(function (string $url) {
            $temp = $this->createTempPng();
            return [
                'temp_path' => $temp,
                'mime_type' => 'image/png',
                'extension' => 'png',
                'size_bytes' => filesize($temp),
                'width' => 1,
                'height' => 1,
            ];
        });

        // Intercept DB::transaction to simulate failure after file staging
        DB::shouldReceive('transaction')
            ->once()
            ->andThrow(new \RuntimeException('Simulated database deadlock during image import'));

        $this->withoutExceptionHandling();

        try {
            $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
                'url' => 'https://example.com/test.png',
            ]);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Simulated database deadlock during image import', $e->getMessage());
        }

        // Verify zero orphaned files left on public disk
        $filesOnDisk = Storage::disk('public')->allFiles("products/{$product->id}");
        $this->assertEmpty($filesOnDisk);
    }

    public function test_imported_image_can_be_deleted_and_promotes_sibling_primary(): void
    {
        $product = $this->createDraftProduct();

        SafeRemoteImageFetcherService::fake(function (string $url) {
            $temp = $this->createTempPng();
            return [
                'temp_path' => $temp,
                'mime_type' => 'image/png',
                'extension' => 'png',
                'size_bytes' => filesize($temp),
                'width' => 1,
                'height' => 1,
            ];
        });

        // Import photo 1 (primary)
        $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://example.com/p1.png',
        ]);

        // Import photo 2 (secondary)
        $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://example.com/p2.png',
        ]);

        $photos = $product->fresh()->images()->orderBy('display_order')->get();
        $this->assertCount(2, $photos);

        // Delete photo 1
        $deleteResp = $this->actingAs($this->owner)->delete("/admin/products/{$product->slug}/images/{$photos[0]->id}");
        $deleteResp->assertRedirect();

        // Photo 2 must now be promoted to primary
        $remaining = $product->fresh()->images()->get();
        $this->assertCount(1, $remaining);
        $this->assertTrue($remaining[0]->is_primary);
    }

    public function test_import_from_url_persists_source_url_in_audit_log_and_projects_to_admin(): void
    {
        $product = $this->createDraftProduct();
        $sourceUrl = 'https://supplier.example.com/images/latitude-9430.png?v=1';

        SafeRemoteImageFetcherService::fake(function (string $url) {
            $temp = $this->createTempPng();
            return [
                'temp_path' => $temp,
                'mime_type' => 'image/png',
                'extension' => 'png',
                'size_bytes' => filesize($temp),
                'width' => 1,
                'height' => 1,
            ];
        });

        $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => $sourceUrl,
        ]);

        // 1. Verify audit log entry
        $audit = AuditLog::where('auditable_type', Product::class)
            ->where('auditable_id', $product->id)
            ->where('action', 'product_image.imported')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('url', $audit->new_values['source']);
        $this->assertSame('https://supplier.example.com/images/latitude-9430.png?v=1', $audit->new_values['source_url']);

        // 2. Verify projection in ProductWizardController::edit
        $response = $this->actingAs($this->owner)->get("/admin/products/{$product->slug}/edit?step=2");
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Products/Edit')
            ->has('images', 1)
            ->where('images.0.source', 'url')
            ->where('images.0.source_url', 'https://supplier.example.com/images/latitude-9430.png?v=1')
            ->where('images.0.url', Storage::disk('public')->url($product->fresh()->images()->first()->image_path))
        );
    }

    public function test_device_upload_marks_source_as_device_and_projects_to_admin(): void
    {
        $product = $this->createDraftProduct();

        $fakeFile = \Illuminate\Http\UploadedFile::fake()->image('laptop_device.png', 100, 100);

        $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images", [
            'images' => [$fakeFile],
        ]);

        // 1. Verify audit log entry
        $audit = AuditLog::where('auditable_type', Product::class)
            ->where('auditable_id', $product->id)
            ->where('action', 'product_image.uploaded')
            ->first();

        $this->assertNotNull($audit);
        $this->assertSame('device', $audit->new_values['source']);

        // 2. Verify projection in ProductWizardController::edit
        $response = $this->actingAs($this->sales)->get("/admin/products/{$product->slug}/edit?step=2");
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Products/Edit')
            ->has('images', 1)
            ->where('images.0.source', 'device')
            ->where('images.0.source_url', null)
        );
    }

    public function test_can_import_valid_webp_image_from_url(): void
    {
        $product = $this->createDraftProduct();

        SafeRemoteImageFetcherService::fake(function (string $url) {
            $temp = tempnam(sys_get_temp_dir(), 'test_webp_');
            file_put_contents($temp, base64_decode('UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA=='));
            return [
                'temp_path' => $temp,
                'mime_type' => 'image/webp',
                'extension' => 'webp',
                'size_bytes' => filesize($temp),
                'width' => 16,
                'height' => 16,
            ];
        });

        $resp = $this->actingAs($this->owner)->post("/admin/products/{$product->slug}/images/import-url", [
            'url' => 'https://example.com/photo.webp',
        ]);

        $resp->assertRedirect();
        $photo = $product->fresh()->images()->first();
        $this->assertNotNull($photo);
        $this->assertStringEndsWith('.webp', $photo->image_path);
    }

    public function test_customer_cannot_access_product_wizard_or_source_urls(): void
    {
        $product = $this->createDraftProduct();

        $response = $this->actingAs($this->customer)->get("/admin/products/{$product->slug}/edit?step=2");
        $response->assertForbidden();
    }

    public function test_legacy_or_unrecorded_image_provenance_is_projected_as_unknown_source(): void
    {
        $product = $this->createDraftProduct();

        // Directly attach an image without any AuditLog entry (simulating legacy image)
        $product->images()->create([
            'image_path' => "products/{$product->id}/legacy_photo.png",
            'alt_text' => 'Legacy unrecorded photo',
            'display_order' => 1,
            'is_primary' => true,
        ]);

        $response = $this->actingAs($this->owner)->get("/admin/products/{$product->slug}/edit?step=2");
        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Products/Edit')
            ->has('images', 1)
            ->where('images.0.source', 'unknown')
            ->where('images.0.source_url', null)
        );
    }
}

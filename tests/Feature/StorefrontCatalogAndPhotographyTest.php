<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StorefrontCatalogAndPhotographyTest extends TestCase
{
    use DatabaseTransactions;

    protected Product $productWithImage;
    protected Product $productWithoutImage;
    protected ProductImage $primaryImg;

    protected function setUp(): void
    {
        parent::setUp();

        $this->productWithImage = Product::where('is_published', true)->orderBy('id')->firstOrFail();
        $this->productWithoutImage = Product::where('is_published', true)->orderBy('id', 'desc')->firstOrFail();

        // Attach primary image to $this->productWithImage inside the transaction
        $this->primaryImg = ProductImage::create([
            'product_id' => $this->productWithImage->id,
            'image_path' => "products/{$this->productWithImage->id}/primary_test.jpg",
            'alt_text' => 'Official hardware photo',
            'display_order' => 1,
            'is_primary' => true,
        ]);
    }

    /**
     * Verify homepage displays at most 8 published products,
     * ordered featured-first with deterministic backfill.
     */
    public function test_homepage_featured_products_ordering_and_deterministic_backfill(): void
    {
        $response = $this->get('/');
        $response->assertOk();

        $response->assertInertia(fn(Assert $page) => $page
            ->component('Storefront/Home')
            ->has('featuredProducts')
            ->where('featuredProducts.0.id', $this->productWithImage->id)
            ->where('featuredProducts.0.primary_image_url', fn($url) => !empty($url) && str_contains($url, 'products/'))
        );

        // Mark productWithoutImage as featured in transaction to test featured-first priority
        $this->productWithoutImage->update(['is_featured' => true]);

        $featuredResponse = $this->get('/');
        $featuredResponse->assertOk();

        $featuredResponse->assertInertia(fn(Assert $page) => $page
            ->component('Storefront/Home')
            ->where('featuredProducts.0.id', $this->productWithoutImage->id)
            ->where('featuredProducts.0.is_featured', true)
            ->where('featuredProducts.1.id', $this->productWithImage->id)
            ->where('featuredProducts.1.is_featured', false)
        );
    }

    /**
     * Verify that draft and archived products are strictly excluded from catalog.
     */
    public function test_homepage_and_shop_exclude_draft_and_archived_products(): void
    {
        $category = Category::firstOrFail();

        // Create draft product inside transaction
        $draft = Product::create([
            'category_id' => $category->id,
            'name' => 'Draft Tablet 2026',
            'slug' => 'draft-tablet-2026',
            'sku' => 'SKU-DRAFT-001',
            'brand' => 'TechDraft',
            'model' => 'T100',
            'spec_summary' => '10-inch Tablet, 4GB RAM, 64GB Storage',
            'specifications' => ['display' => '10 inch', 'ram' => '4GB'],
            'base_price_kobo' => 15000000,
            'cost_price_kobo' => 10000000,
            'is_published' => false,
            'is_draft' => true,
            'is_archived' => false,
            'is_featured' => false,
        ]);

        // Create archived product inside transaction
        $archived = Product::create([
            'category_id' => $category->id,
            'name' => 'Archived Legacy Server',
            'slug' => 'archived-legacy-server',
            'sku' => 'SKU-ARCH-001',
            'brand' => 'OldTech',
            'model' => 'S500',
            'spec_summary' => 'Rackmount 1U Server, 32GB RAM',
            'specifications' => ['form_factor' => '1U', 'ram' => '32GB'],
            'base_price_kobo' => 25000000,
            'cost_price_kobo' => 18000000,
            'is_published' => true,
            'is_draft' => false,
            'is_archived' => true,
            'is_featured' => false,
        ]);

        $homeResponse = $this->get('/');
        $homeResponse->assertOk();
        $homeResponse->assertInertia(fn(Assert $page) => $page
            ->component('Storefront/Home')
            ->where('featuredProducts', function ($items) use ($draft, $archived) {
                $ids = collect($items)->pluck('id');
                return !$ids->contains($draft->id) && !$ids->contains($archived->id);
            })
        );

        $shopResponse = $this->get('/shop');
        $shopResponse->assertOk();
        $shopResponse->assertInertia(fn(Assert $page) => $page
            ->component('Storefront/Shop')
            ->where('products.data', function ($items) use ($draft, $archived) {
                $ids = collect($items)->pluck('id');
                return !$ids->contains($draft->id) && !$ids->contains($archived->id);
            })
        );

        // Product detail for draft returns 404
        $this->get("/products/{$draft->slug}")->assertNotFound();

        // Product detail for archived returns 404
        $this->get("/products/{$archived->slug}")->assertNotFound();
    }

    /**
     * Verify primary image URL and alt text serialization and null fallback.
     */
    public function test_primary_image_serialization_and_fallback(): void
    {
        $response = $this->get('/shop');
        $response->assertOk();

        $response->assertInertia(fn(Assert $page) => $page
            ->component('Storefront/Shop')
            ->where('products.data', function ($items) {
                $collection = collect($items);
                $cardWithImg = $collection->firstWhere('id', $this->productWithImage->id);
                $cardWithoutImg = $collection->firstWhere('id', $this->productWithoutImage->id);

                return !empty($cardWithImg['primary_image_url'])
                    && str_contains($cardWithImg['primary_image_url'], 'products/')
                    && $cardWithImg['primary_image_alt'] === 'Official hardware photo'
                    && is_null($cardWithoutImg['primary_image_url']);
            })
        );
    }

    /**
     * Verify product detail endpoint returns complete ordered image gallery.
     */
    public function test_product_detail_gallery_serialization(): void
    {
        $response = $this->get("/products/{$this->productWithImage->slug}");
        $response->assertOk();

        $response->assertInertia(fn(Assert $page) => $page
            ->component('Storefront/ProductDetail')
            ->has('product.images', 1)
            ->where('product.images.0.is_primary', true)
            ->where('product.primary_image_url', fn($url) => !empty($url) && str_contains($url, 'products/'))
            ->where('product.primary_image_alt', 'Official hardware photo')
            ->has('product.stock_badge')
            ->has('product.price_naira')
        );

        // Add additional images in transaction to verify multi-image gallery ordering
        ProductImage::create([
            'product_id' => $this->productWithImage->id,
            'image_path' => "products/{$this->productWithImage->id}/side_view.jpg",
            'alt_text' => 'Side view',
            'display_order' => 5,
            'is_primary' => false,
        ]);

        ProductImage::create([
            'product_id' => $this->productWithImage->id,
            'image_path' => "products/{$this->productWithImage->id}/rear_ports.jpg",
            'alt_text' => 'Rear ports view',
            'display_order' => 2,
            'is_primary' => false,
        ]);

        $multiResponse = $this->get("/products/{$this->productWithImage->slug}");
        $multiResponse->assertOk();

        $multiResponse->assertInertia(fn(Assert $page) => $page
            ->component('Storefront/ProductDetail')
            ->has('product.images', 3)
            ->where('product.images.0.display_order', 1)
            ->where('product.images.1.display_order', 2)
            ->where('product.images.2.display_order', 5)
        );
    }

    /**
     * Verify strict concealment of internal cost price and warehouse inventory counts.
     */
    public function test_sensitive_financial_and_inventory_data_concealment(): void
    {
        // 1. Check Homepage
        $home = $this->get('/');
        $home->assertOk();
        $home->assertInertia(function (Assert $page) {
            $products = $page->toArray()['props']['featuredProducts'];
            foreach ($products as $p) {
                $this->assertArrayNotHasKey('cost_price_kobo', $p);
                $this->assertArrayNotHasKey('cost_price', $p);
                $this->assertArrayNotHasKey('on_hand', $p);
                $this->assertArrayNotHasKey('reserved', $p);
                $this->assertArrayNotHasKey('quantity_on_hand', $p);
                $this->assertArrayNotHasKey('quantity_reserved', $p);
                $this->assertArrayHasKey('stock_badge', $p);
                $this->assertContains($p['stock_badge'], ['in_stock', 'low_stock', 'out_of_stock']);
            }
        });

        // 2. Check Shop
        $shop = $this->get('/shop');
        $shop->assertOk();
        $shop->assertInertia(function (Assert $page) {
            $products = $page->toArray()['props']['products']['data'];
            foreach ($products as $p) {
                $this->assertArrayNotHasKey('cost_price_kobo', $p);
                $this->assertArrayNotHasKey('on_hand', $p);
                $this->assertArrayNotHasKey('reserved', $p);
                $this->assertArrayHasKey('stock_badge', $p);
            }
        });

        // 3. Check Product Detail
        $detail = $this->get("/products/{$this->productWithImage->slug}");
        $detail->assertOk();
        $detail->assertInertia(function (Assert $page) {
            $p = $page->toArray()['props']['product'];
            $this->assertArrayNotHasKey('cost_price_kobo', $p);
            $this->assertArrayNotHasKey('cost_price', $p);
            $this->assertArrayNotHasKey('on_hand', $p);
            $this->assertArrayNotHasKey('reserved', $p);
            $this->assertArrayHasKey('stock_badge', $p);
        });
    }

    /**
     * Verify shop filtering and sorting.
     */
    public function test_shop_filtering_and_sorting(): void
    {
        // Filter by laptops category
        $laptopResponse = $this->get('/shop?category=laptops');
        $laptopResponse->assertOk();
        $laptopResponse->assertInertia(fn(Assert $page) => $page
            ->component('Storefront/Shop')
            ->where('filters.category', 'laptops')
            ->where('products.data', function ($items) {
                $categories = collect($items)->pluck('category_slug')->unique();
                return $categories->count() === 1 && $categories->first() === 'laptops';
            })
        );

        // Sort by price low to high
        $priceLowResponse = $this->get('/shop?sort=price_low');
        $priceLowResponse->assertOk();
        $priceLowResponse->assertInertia(fn(Assert $page) => $page
            ->component('Storefront/Shop')
            ->where('products.data', function ($items) {
                $prices = collect($items)->pluck('base_price_kobo')->all();
                $sorted = $prices;
                sort($sorted);
                return $prices === $sorted;
            })
        );

        // Sort by price high to low
        $priceHighResponse = $this->get('/shop?sort=price_high');
        $priceHighResponse->assertOk();
        $priceHighResponse->assertInertia(fn(Assert $page) => $page
            ->component('Storefront/Shop')
            ->where('products.data', function ($items) {
                $prices = collect($items)->pluck('base_price_kobo')->all();
                $sorted = $prices;
                rsort($sorted);
                return $prices === $sorted;
            })
        );
    }
}

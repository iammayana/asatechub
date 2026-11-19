<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\LaunchSetting;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class StorefrontController extends Controller
{
    /**
     * Display the ASATECHUB Customer Storefront Homepage.
     */
    public function index(): Response
    {
        $categories = Category::where('is_active', true)
            ->orderBy('display_order')
            ->get(['id', 'name', 'slug', 'description']);

        $featuredProducts = Product::where('is_published', true)
            ->where('is_archived', false)
            ->with(['inventory', 'category', 'primaryImage'])
            ->orderBy('is_featured', 'desc')
            ->orderBy('id', 'asc')
            ->limit(8)
            ->get()
            ->map(fn(Product $p) => $this->formatProductCard($p));

        return Inertia::render('Storefront/Home', [
            'categories' => $categories,
            'featuredProducts' => $featuredProducts,
            'bankConfigured' => LaunchSetting::areBankDetailsConfigured(),
        ]);
    }

    /**
     * Display the Product Catalog / Shop.
     */
    public function shop(Request $request): Response
    {
        $selectedCategory = $request->query('category');
        $searchQuery = trim((string) $request->query('search', ''));
        $sort = $request->query('sort', 'featured');

        $categories = Category::where('is_active', true)
            ->orderBy('display_order')
            ->get(['id', 'name', 'slug']);

        $query = Product::where('is_published', true)
            ->where('is_archived', false)
            ->with(['inventory', 'category', 'primaryImage']);

        if (!empty($selectedCategory)) {
            $query->whereHas('category', function ($q) use ($selectedCategory) {
                $q->where('slug', $selectedCategory);
            });
        }

        if (!empty($searchQuery)) {
            $query->where(function ($q) use ($searchQuery) {
                $q->where('name', 'like', "%{$searchQuery}%")
                    ->orWhere('brand', 'like', "%{$searchQuery}%")
                    ->orWhere('spec_summary', 'like', "%{$searchQuery}%");
            });
        }

        match ($sort) {
            'price_low' => $query->orderBy('base_price_kobo', 'asc')->orderBy('id', 'asc'),
            'price_high' => $query->orderBy('base_price_kobo', 'desc')->orderBy('id', 'asc'),
            'newest' => $query->orderBy('id', 'desc'),
            'featured' => $query->orderBy('is_featured', 'desc')->orderBy('id', 'asc'),
            default => $query->orderBy('is_featured', 'desc')->orderBy('id', 'asc'),
        };

        $products = $query->paginate(12)->withQueryString()->through(
            fn(Product $p) => $this->formatProductCard($p)
        );

        return Inertia::render('Storefront/Shop', [
            'categories' => $categories,
            'products' => $products,
            'filters' => [
                'category' => $selectedCategory,
                'search' => $searchQuery,
                'sort' => $sort,
            ],
            'bankConfigured' => LaunchSetting::areBankDetailsConfigured(),
        ]);
    }

    /**
     * Display Single Product Detail View.
     */
    public function show(string $slug): Response
    {
        $product = Product::where('slug', $slug)
            ->where('is_published', true)
            ->where('is_archived', false)
            ->with([
                'inventory',
                'category',
                'images' => fn($q) => $q->orderBy('display_order', 'asc')->orderBy('id', 'asc'),
                'primaryImage',
            ])
            ->firstOrFail();

        $inv = $product->inventory;
        $available = $inv ? max(0, $inv->on_hand - $inv->reserved) : 0;
        $stockBadge = match (true) {
            $available <= 0 => 'out_of_stock',
            $available <= ($inv->low_stock_threshold ?? 3) => 'low_stock',
            default => 'in_stock',
        };

        $galleryImages = $product->images->map(function ($img) {
            return [
                'id' => $img->id,
                'image_url' => Storage::disk('public')->url($img->image_path),
                'alt_text' => $img->alt_text ?: '',
                'is_primary' => (bool) $img->is_primary,
                'display_order' => (int) $img->display_order,
            ];
        })->values()->all();

        $primaryImageUrl = $product->primaryImage
            ? Storage::disk('public')->url($product->primaryImage->image_path)
            : ($galleryImages[0]['image_url'] ?? null);

        $primaryImageAlt = $product->primaryImage?->alt_text ?: $product->name;

        return Inertia::render('Storefront/ProductDetail', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'brand' => $product->brand,
                'category_name' => $product->category?->name,
                'category_slug' => $product->category?->slug,
                'spec_summary' => $product->spec_summary,
                'specifications' => $product->specifications ?? [],
                'base_price_kobo' => $product->base_price_kobo,
                'price_naira' => number_format($product->base_price_kobo / 100, 2),
                'compare_at_price_naira' => $product->compare_at_price_kobo ? number_format($product->compare_at_price_kobo / 100, 2) : null,
                'stock_badge' => $stockBadge,
                'is_available' => $available > 0,
                'is_featured' => (bool) $product->is_featured,
                'primary_image_url' => $primaryImageUrl,
                'primary_image_alt' => $primaryImageAlt,
                'images' => $galleryImages,
            ],
            'bankConfigured' => LaunchSetting::areBankDetailsConfigured(),
        ]);
    }

    /**
     * Helper to format product data for customer presentation.
     * Strictly conceals internal warehouse counts, margins, and reserved balances.
     *
     * @return array<string, mixed>
     */
    private function formatProductCard(Product $p): array
    {
        $inv = $p->inventory;
        $available = $inv ? max(0, $inv->on_hand - $inv->reserved) : 0;
        $stockBadge = match (true) {
            $available <= 0 => 'out_of_stock',
            $available <= ($inv->low_stock_threshold ?? 3) => 'low_stock',
            default => 'in_stock',
        };

        $primaryImageUrl = null;
        $primaryImageAlt = null;
        if ($p->primaryImage) {
            $primaryImageUrl = Storage::disk('public')->url($p->primaryImage->image_path);
            $primaryImageAlt = $p->primaryImage->alt_text ?: $p->name;
        }

        return [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'brand' => $p->brand,
            'category_name' => $p->category?->name,
            'category_slug' => $p->category?->slug,
            'spec_summary' => $p->spec_summary,
            'base_price_kobo' => $p->base_price_kobo,
            'price_naira' => number_format($p->base_price_kobo / 100, 2),
            'compare_at_price_naira' => $p->compare_at_price_kobo ? number_format($p->compare_at_price_kobo / 100, 2) : null,
            'stock_badge' => $stockBadge,
            'is_available' => $available > 0,
            'is_featured' => (bool) $p->is_featured,
            'primary_image_url' => $primaryImageUrl,
            'primary_image_alt' => $primaryImageAlt,
        ];
    }
}

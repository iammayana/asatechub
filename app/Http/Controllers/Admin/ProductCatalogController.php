<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProductCatalogController extends Controller
{
    /**
     * Display the administrative product catalog grid.
     * Authorized for Owner and Sales staff.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (!$user || !$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            abort(403, 'Unauthorized: Access to administrative product catalog is restricted to active Owner and Sales staff.');
        }

        // Graceful sanitization & bounding of query parameters
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);

        $categorySlug = mb_substr(trim((string) $request->query('category', '')), 0, 50);

        $status = (string) $request->query('status', 'all');
        if (!in_array($status, ['all', 'published', 'draft', 'archived'], true)) {
            $status = 'all';
        }

        $stockFilter = (string) $request->query('stock', 'all');
        if (!in_array($stockFilter, ['all', 'in_stock', 'low_stock', 'out_of_stock'], true)) {
            $stockFilter = 'all';
        }

        $sortField = (string) $request->query('sort', 'created_at');
        $allowedSorts = ['name', 'base_price_kobo', 'created_at', 'sku'];
        if (!in_array($sortField, $allowedSorts, true)) {
            $sortField = 'created_at';
        }

        $sortOrder = strtolower((string) $request->query('order', 'desc'));
        if (!in_array($sortOrder, ['asc', 'desc'], true)) {
            $sortOrder = 'desc';
        }

        $perPage = (int) $request->query('per_page', 15);
        if ($perPage < 5 || $perPage > 100) {
            $perPage = 15;
        }

        $query = Product::query()->with(['category', 'inventory', 'primaryImage']);

        // Search by name, SKU, brand, model with escaped SQL LIKE wildcards
        if ($escapedSearch !== '') {
            $query->where(function ($q) use ($escapedSearch) {
                $q->where('name', 'like', "%{$escapedSearch}%")
                    ->orWhere('sku', 'like', "%{$escapedSearch}%")
                    ->orWhere('brand', 'like', "%{$escapedSearch}%")
                    ->orWhere('model', 'like', "%{$escapedSearch}%");
            });
        }

        // Category filter
        if ($categorySlug !== '' && $categorySlug !== 'all') {
            $query->whereHas('category', function ($q) use ($categorySlug) {
                $q->where('slug', $categorySlug)->orWhere('name', $categorySlug);
            });
        }

        // Lifecycle status filter
        if ($status === 'published') {
            $query->where('is_published', true)->where('is_archived', false);
        } elseif ($status === 'draft') {
            $query->where('is_draft', true)->where('is_archived', false);
        } elseif ($status === 'archived') {
            $query->where('is_archived', true);
        }

        // Stock filter based on authoritative formula: Available = on_hand - reserved
        if ($stockFilter === 'in_stock') {
            $query->whereHas('inventory', function ($q) {
                $q->whereRaw('(on_hand - reserved) > low_stock_threshold');
            });
        } elseif ($stockFilter === 'low_stock') {
            $query->whereHas('inventory', function ($q) {
                $q->whereRaw('(on_hand - reserved) > 0 AND (on_hand - reserved) <= low_stock_threshold');
            });
        } elseif ($stockFilter === 'out_of_stock') {
            $query->where(function ($sub) {
                $sub->whereDoesntHave('inventory')
                    ->orWhereHas('inventory', function ($q) {
                        $q->whereRaw('(on_hand - reserved) <= 0');
                    });
            });
        }

        // Allowlisted ordering
        $query->orderBy($sortField, $sortOrder);

        // Server-side bounded pagination
        $paginator = $query->paginate($perPage)->withQueryString();

        $isOwner = $user->isOwner();

        // Transform collection to strict, role-safe DTO items
        $transformedItems = $paginator->getCollection()->map(function (Product $product) use ($isOwner) {
            $inventory = $product->inventory;
            $hasInventory = $inventory !== null;
            $onHand = $hasInventory ? (int) $inventory->on_hand : null;
            $reserved = $hasInventory ? (int) $inventory->reserved : null;
            $threshold = $inventory?->low_stock_threshold ?? 2;

            $hasWarning = false;
            $warningNote = null;

            if (!$hasInventory) {
                $hasWarning = true;
                $warningNote = 'Inventory record missing for this product.';
                $available = null;
                $stockStatus = 'out_of_stock';
            } elseif ($onHand < $reserved || $onHand < 0 || $reserved < 0) {
                // Invariant On Hand >= Reserved >= 0 breached.
                // Truthful calculation without silent clamping.
                $hasWarning = true;
                $warningNote = "Data inconsistency: Invariant On Hand ({$onHand}) >= Reserved ({$reserved}) >= 0 breached. Reconciliation required.";
                $available = $onHand - $reserved;
                $stockStatus = 'out_of_stock';
            } else {
                $available = $onHand - $reserved;
                if ($available > $threshold) {
                    $stockStatus = 'in_stock';
                } elseif ($available > 0) {
                    $stockStatus = 'low_stock';
                } else {
                    $stockStatus = 'out_of_stock';
                }
            }

            $primaryImg = $product->primaryImage;

            $item = [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $product->sku ?? '—',
                'brand' => $product->brand ?: '—',
                'model' => $product->model ?: '—',
                'condition' => $product->condition,
                'category' => $product->category ? [
                    'id' => $product->category->id,
                    'name' => $product->category->name,
                    'slug' => $product->category->slug,
                ] : null,
                'primary_image' => $primaryImg ? [
                    'id' => $primaryImg->id,
                    'image_path' => $primaryImg->image_path,
                    'url' => Storage::disk('public')->url($primaryImg->image_path),
                    'alt_text' => $primaryImg->alt_text ?: "{$product->name} primary photo",
                ] : null,
                'is_published' => (bool) $product->is_published,
                'is_draft' => (bool) $product->is_draft,
                'is_archived' => (bool) $product->is_archived,
                'base_price_kobo' => $product->base_price_kobo,
                'base_price_formatted' => Money::fromKobo($product->base_price_kobo)->formatted(),
                'stock' => [
                    'has_inventory' => $hasInventory,
                    'on_hand' => $onHand,
                    'reserved' => $reserved,
                    'available' => $available,
                    'threshold' => $threshold,
                    'status' => $stockStatus,
                    'has_reconciliation_warning' => $hasWarning,
                    'reconciliation_note' => $warningNote,
                ],
            ];

            /*
            |----------------------------------------------------------------------
            | SENSITIVE SECURITY BOUNDARY: Cost Price & Margin Confidentiality
            |----------------------------------------------------------------------
            | AGENTS.md §4: Owner alone controls cost price/margins.
            | Sales staff MUST NEVER receive cost_price_kobo, margins, or supplier costs.
            */
            if ($isOwner) {
                $costKobo = $product->cost_price_kobo;
                $item['cost_price_kobo'] = $costKobo;
                $item['cost_price_formatted'] = $costKobo !== null ? Money::fromKobo($costKobo)->formatted() : null;
                $item['margin_percent'] = ($costKobo !== null && $product->base_price_kobo > 0)
                    ? round((($product->base_price_kobo - $costKobo) / $product->base_price_kobo) * 100, 1)
                    : null;
                $item['margin_basis_note'] = 'Current estimated margin based on list price and unit cost. Not realized historical profit.';
            }

            return $item;
        });

        $paginator->setCollection($transformedItems);

        // Fetch categories for filtering
        $categories = Category::where('is_active', true)
            ->orderBy('display_order')
            ->get(['id', 'name', 'slug']);

        // Aggregate summary counts for quick filtering chips
        $counts = [
            'total' => Product::count(),
            'published' => Product::where('is_published', true)->where('is_archived', false)->count(),
            'draft' => Product::where('is_draft', true)->where('is_archived', false)->count(),
            'archived' => Product::where('is_archived', true)->count(),
            'low_stock' => Inventory::whereRaw('(on_hand - reserved) > 0 AND (on_hand - reserved) <= low_stock_threshold')->count(),
            'out_of_stock' => Inventory::whereRaw('(on_hand - reserved) <= 0')->count(),
        ];

        return Inertia::render('Admin/Products/Index', [
            'products' => $paginator,
            'categories' => $categories,
            'counts' => $counts,
            'filters' => [
                'search' => $search,
                'category' => $categorySlug,
                'status' => $status,
                'stock' => $stockFilter,
                'sort' => $sortField,
                'order' => $sortOrder,
                'per_page' => $perPage,
            ],
            'canManageCosts' => $isOwner,
        ]);
    }

    /**
     * Display the read-only administrative inventory balance screen.
     * Authorized for Owner and Sales staff.
     */
    public function inventory(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (!$user || !$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            abort(403, 'Unauthorized: Access to administrative inventory balances is restricted to active Owner and Sales staff.');
        }

        // Graceful sanitization & bounding of query parameters
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);

        $categorySlug = mb_substr(trim((string) $request->query('category', '')), 0, 50);

        $stockHealth = (string) $request->query('stock_health', 'all');
        if (!in_array($stockHealth, ['all', 'healthy', 'low_stock', 'out_of_stock'], true)) {
            $stockHealth = 'all';
        }

        $sortField = (string) $request->query('sort', 'name');
        $allowedSorts = ['name', 'sku', 'on_hand', 'available', 'low_stock_threshold'];
        if (!in_array($sortField, $allowedSorts, true)) {
            $sortField = 'name';
        }

        $sortOrder = strtolower((string) $request->query('order', 'asc'));
        if (!in_array($sortOrder, ['asc', 'desc'], true)) {
            $sortOrder = 'asc';
        }

        $perPage = (int) $request->query('per_page', 15);
        if ($perPage < 5 || $perPage > 100) {
            $perPage = 15;
        }

        $query = Product::query()
            ->with(['category', 'inventory'])
            ->where('is_archived', false);

        if ($escapedSearch !== '') {
            $query->where(function ($q) use ($escapedSearch) {
                $q->where('name', 'like', "%{$escapedSearch}%")
                    ->orWhere('sku', 'like', "%{$escapedSearch}%")
                    ->orWhere('brand', 'like', "%{$escapedSearch}%");
            });
        }

        if ($categorySlug !== '' && $categorySlug !== 'all') {
            $query->whereHas('category', function ($q) use ($categorySlug) {
                $q->where('slug', $categorySlug)->orWhere('name', $categorySlug);
            });
        }

        // Filter stock health: Available = on_hand - reserved
        if ($stockHealth === 'healthy') {
            $query->whereHas('inventory', function ($q) {
                $q->whereRaw('(on_hand - reserved) > low_stock_threshold');
            });
        } elseif ($stockHealth === 'low_stock') {
            $query->whereHas('inventory', function ($q) {
                $q->whereRaw('(on_hand - reserved) > 0 AND (on_hand - reserved) <= low_stock_threshold');
            });
        } elseif ($stockHealth === 'out_of_stock') {
            $query->where(function ($sub) {
                $sub->whereDoesntHave('inventory')
                    ->orWhereHas('inventory', function ($q) {
                        $q->whereRaw('(on_hand - reserved) <= 0');
                    });
            });
        }

        // Sorting with leftJoin to preserve products without inventory relations
        if (in_array($sortField, ['on_hand', 'available', 'low_stock_threshold'], true)) {
            $query->leftJoin('inventories', 'products.id', '=', 'inventories.product_id')
                ->select('products.*');

            if ($sortField === 'available') {
                $query->orderByRaw("(COALESCE(inventories.on_hand, 0) - COALESCE(inventories.reserved, 0)) {$sortOrder}");
            } else {
                $query->orderByRaw("COALESCE(inventories.{$sortField}, 0) {$sortOrder}");
            }
        } else {
            $query->orderBy($sortField, $sortOrder);
        }

        $paginator = $query->paginate($perPage)->withQueryString();

        // Strict read-only DTO transformation; zero supplier cost leakage
        $transformed = $paginator->getCollection()->map(function (Product $product) {
            $inventory = $product->inventory;
            $hasInventory = $inventory !== null;
            $onHand = $hasInventory ? (int) $inventory->on_hand : null;
            $reserved = $hasInventory ? (int) $inventory->reserved : null;
            $threshold = $inventory?->low_stock_threshold ?? 2;

            $hasWarning = false;
            $warningNote = null;

            if (!$hasInventory) {
                $hasWarning = true;
                $warningNote = 'Inventory record missing for this product.';
                $available = null;
                $health = 'out_of_stock';
            } elseif ($onHand < $reserved || $onHand < 0 || $reserved < 0) {
                // Invariant On Hand >= Reserved >= 0 breached.
                // Truthful calculation without silent clamping.
                $hasWarning = true;
                $warningNote = "Data inconsistency: Invariant On Hand ({$onHand}) >= Reserved ({$reserved}) >= 0 breached. Reconciliation required.";
                $available = $onHand - $reserved;
                $health = 'out_of_stock';
            } else {
                $available = $onHand - $reserved;
                if ($available > $threshold) {
                    $health = 'healthy';
                } elseif ($available > 0) {
                    $health = 'low_stock';
                } else {
                    $health = 'out_of_stock';
                }
            }

            return [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $product->sku ?? '—',
                'category_name' => $product->category?->name ?? 'Uncategorized',
                'has_inventory' => $hasInventory,
                'on_hand' => $onHand,
                'reserved' => $reserved,
                'available' => $available,
                'threshold' => $threshold,
                'stock_health' => $health,
                'has_reconciliation_warning' => $hasWarning,
                'reconciliation_note' => $warningNote,
                'is_published' => (bool) $product->is_published,
            ];
        });

        $paginator->setCollection($transformed);

        $categories = Category::where('is_active', true)
            ->orderBy('display_order')
            ->get(['id', 'name', 'slug']);

        $summary = [
            'total_items' => Product::where('is_archived', false)->count(),
            'healthy_items' => Inventory::whereRaw('(on_hand - reserved) > low_stock_threshold')->count(),
            'low_stock_items' => Inventory::whereRaw('(on_hand - reserved) > 0 AND (on_hand - reserved) <= low_stock_threshold')->count(),
            'out_of_stock_items' => Inventory::whereRaw('(on_hand - reserved) <= 0')->count(),
        ];

        return Inertia::render('Admin/Inventory/Index', [
            'inventory' => $paginator,
            'categories' => $categories,
            'summary' => $summary,
            'filters' => [
                'search' => $search,
                'category' => $categorySlug,
                'stock_health' => $stockHealth,
                'sort' => $sortField,
                'order' => $sortOrder,
                'per_page' => $perPage,
            ],
        ]);
    }
}

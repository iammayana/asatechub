<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductDraftRequest;
use App\Http\Requests\Admin\UpdateProductDraftRequest;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductAdministrationService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProductWizardController extends Controller
{
    public function __construct(
        protected ProductAdministrationService $productAdminService
    ) {}

    /**
     * Show the step-based product creation screen (starts at Step 1).
     */
    public function create(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $categories = Category::query()
            ->whereIn('slug', ProductAdministrationService::OFFICIAL_CATEGORIES)
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        $conditions = [
            ['value' => 'brand_new', 'label' => 'Brand New'],
            ['value' => 'open_box', 'label' => 'Open Box'],
            ['value' => 'certified_refurbished', 'label' => 'Certified Refurbished'],
        ];

        return Inertia::render('Admin/Products/Create', [
            'categories' => $categories,
            'conditions' => $conditions,
            'canManageCosts' => $user->isOwner(),
            'userRole' => $user->role,
        ]);
    }

    /**
     * Store a newly initialized product draft and proceed to Step 2.
     */
    public function store(StoreProductDraftRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $product = $this->productAdminService->createDraft($user, $request->validated());

        return redirect()
            ->route('admin.products.edit', ['product' => $product->slug, 'step' => 2])
            ->with('success', "Draft product '{$product->name}' created. Proceed with uploading product photographs.");
    }

    /**
     * Show the 5-step product wizard for editing an existing product.
     */
    public function edit(Request $request, Product $product): Response
    {
        /** @var User $user */
        $user = $request->user();

        // Eager load relationships
        $product->load([
            'category:id,name,slug',
            'images' => fn($q) => $q->orderBy('display_order'),
            'inventory',
        ]);

        $categories = Category::query()
            ->whereIn('slug', ProductAdministrationService::OFFICIAL_CATEGORIES)
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        $conditions = [
            ['value' => 'brand_new', 'label' => 'Brand New'],
            ['value' => 'open_box', 'label' => 'Open Box'],
            ['value' => 'certified_refurbished', 'label' => 'Certified Refurbished'],
        ];

        // Format financial details based on role (Owner only for costs and margins)
        $costPriceKobo = null;
        $costPriceFormatted = null;
        $marginPercent = null;
        $marginBasisNote = null;

        if ($user->isOwner()) {
            $costPriceKobo = $product->cost_price_kobo;
            if ($costPriceKobo !== null) {
                $costPriceFormatted = Money::fromKobo($costPriceKobo)->formatted();
                if ($product->base_price_kobo > 0) {
                    $margin = (($product->base_price_kobo - $costPriceKobo) / $product->base_price_kobo) * 100;
                    $marginPercent = round($margin, 1);
                    $marginBasisNote = "Gross margin calculated as (Selling Price − Cost Price) / Selling Price ({$marginPercent}%).";
                }
            }
        }

        // Inventory status
        $inventory = $product->inventory;
        $stockData = [
            'has_inventory' => $inventory !== null,
            'on_hand' => $inventory ? (int) $inventory->on_hand : 0,
            'reserved' => $inventory ? (int) $inventory->reserved : 0,
            'available' => $inventory ? (int) $inventory->available : 0,
            'threshold' => $inventory ? (int) $inventory->low_stock_threshold : 2,
            'status' => $inventory ? $inventory->stock_status : 'out_of_stock',
        ];

        // Query immutable audit logs for this product's images to retrieve durable origin metadata without schema alterations
        $imageAuditLogs = AuditLog::query()
            ->where('auditable_type', Product::class)
            ->where('auditable_id', $product->id)
            ->whereIn('action', ['product_image.imported', 'product_image.uploaded'])
            ->get();

        $originsByImageId = [];
        foreach ($imageAuditLogs as $log) {
            $newVals = $log->new_values ?? [];
            if (isset($newVals['image_id'])) {
                $originsByImageId[(int) $newVals['image_id']] = [
                    'source' => $newVals['source'] ?? ($log->action === 'product_image.imported' ? 'url' : 'device'),
                    'source_url' => $newVals['source_url'] ?? null,
                ];
            }
        }

        // Images mapped
        $images = $product->images->map(function ($img) use ($originsByImageId, $user) {
            $origin = $originsByImageId[$img->id] ?? ['source' => 'unknown', 'source_url' => null];
            $isStaff = $user->isOwner() || $user->isSales();

            return [
                'id' => $img->id,
                'image_path' => $img->image_path,
                'url' => Storage::disk('public')->url($img->image_path),
                'alt_text' => $img->alt_text ?? '',
                'display_order' => (int) $img->display_order,
                'is_primary' => (bool) $img->is_primary,
                'source' => $isStaff ? $origin['source'] : 'unknown',
                'source_url' => $isStaff ? $origin['source_url'] : null,
            ];
        });

        // Publication checklist verification
        $checklist = [
            'has_name' => !empty(trim((string) $product->name)),
            'has_category' => $product->category_id !== null,
            'has_brand_model' => !empty(trim((string) $product->brand)) && !empty(trim((string) $product->model)),
            'has_condition' => !empty($product->condition),
            'has_spec_summary' => !empty(trim((string) $product->spec_summary)),
            'has_sku' => !empty(trim((string) $product->sku)),
            'has_photos' => $product->images->count() > 0,
            'has_primary_photo' => $product->images->where('is_primary', true)->count() > 0,
            'all_photos_have_alt' => $product->images->count() > 0 && $product->images->every(fn($img) => !empty(trim((string) $img->alt_text))),
            'has_selling_price' => (int) $product->base_price_kobo > 0,
            'has_inventory' => $inventory !== null,
        ];

        $isReadyToPublish = !in_array(false, array_values($checklist), true) && !$product->is_archived;

        $step = (int) $request->query('step', 1);
        if ($step < 1 || $step > 5) {
            $step = 1;
        }

        return Inertia::render('Admin/Products/Edit', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $product->sku ?? '',
                'brand' => $product->brand,
                'model' => $product->model,
                'condition' => $product->condition,
                'spec_summary' => $product->spec_summary,
                'specifications' => $product->specifications ?? [],
                'short_description' => $product->short_description ?? '',
                'full_description' => $product->full_description ?? '',
                'warranty_note' => $product->warranty_note ?? '',
                'delivery_note' => $product->delivery_note ?? '',
                'bin_location' => $product->bin_location ?? '',
                'base_price_kobo' => (int) $product->base_price_kobo,
                'base_price_formatted' => Money::fromKobo((int) $product->base_price_kobo)->formatted(),
                'compare_at_price_kobo' => $product->compare_at_price_kobo ? (int) $product->compare_at_price_kobo : null,
                'compare_at_price_formatted' => $product->compare_at_price_kobo ? Money::fromKobo((int) $product->compare_at_price_kobo)->formatted() : null,
                'cost_price_kobo' => $costPriceKobo,
                'cost_price_formatted' => $costPriceFormatted,
                'margin_percent' => $marginPercent,
                'margin_basis_note' => $marginBasisNote,
                'category_id' => $product->category_id,
                'category' => $product->category ? [
                    'id' => $product->category->id,
                    'name' => $product->category->name,
                    'slug' => $product->category->slug,
                ] : null,
                'is_published' => (bool) $product->is_published,
                'is_draft' => (bool) $product->is_draft,
                'is_archived' => (bool) $product->is_archived,
                'created_at' => $product->created_at?->toIso8601String(),
                'updated_at' => $product->updated_at?->toIso8601String(),
            ],
            'images' => $images,
            'stock' => $stockData,
            'checklist' => $checklist,
            'isReadyToPublish' => $isReadyToPublish,
            'categories' => $categories,
            'conditions' => $conditions,
            'canManageCosts' => $user->isOwner(),
            'userRole' => $user->role,
            'step' => $step,
        ]);
    }

    /**
     * Update product details from any step of the wizard.
     */
    public function update(UpdateProductDraftRequest $request, Product $product): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validated();

        $this->productAdminService->updateProduct($user, $product, $validated);

        // Update inventory low stock threshold if supplied
        if (array_key_exists('low_stock_threshold', $validated) && $product->inventory) {
            $product->inventory->update([
                'low_stock_threshold' => (int) $validated['low_stock_threshold'],
            ]);
        }

        $nextStep = $request->input('_next_step');
        $targetStep = $nextStep ? (int) $nextStep : (int) $request->input('step', 1);

        return redirect()
            ->route('admin.products.edit', ['product' => $product->fresh()->slug, 'step' => $targetStep])
            ->with('success', 'Product changes saved successfully.');
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApproveStockCountRequest;
use App\Http\Requests\Admin\RecordStockCountItemRequest;
use App\Http\Requests\Admin\RejectStockCountRequest;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\User;
use App\Services\StockCountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

class StockCountController extends Controller
{
    public function __construct(
        protected StockCountService $stockCountService
    ) {}

    /**
     * List all physical stock count sessions.
     * Authorized for Owner and Sales staff.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (!$user || !$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            abort(403, 'Unauthorized: Access to stock count sessions is restricted to active Owner and Sales staff.');
        }

        $status = (string) $request->query('status', 'all');
        if (!in_array($status, ['all', StockCount::STATUS_DRAFT, StockCount::STATUS_SUBMITTED, StockCount::STATUS_APPROVED, StockCount::STATUS_REJECTED], true)) {
            $status = 'all';
        }

        $query = StockCount::with(['createdByStaff', 'reviewedByStaff'])
            ->withCount([
                'items',
                'items as discrepancies_count' => function ($q) {
                    $q->where('difference', '!=', 0);
                },
            ])
            ->orderBy('created_at', 'desc');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $paginator = $query->paginate(15)->withQueryString();

        $transformed = $paginator->getCollection()->map(function (StockCount $item) {
            return [
                'id' => $item->id,
                'count_reference' => $item->count_reference,
                'status' => $item->status,
                'items_count' => $item->items_count,
                'discrepancies_count' => $item->discrepancies_count,
                'created_by' => $item->createdByStaff?->name ?? 'Staff',
                'created_at' => $item->created_at?->toISOString(),
                'submitted_at' => $item->submitted_at?->toISOString(),
                'reviewed_by' => $item->reviewedByStaff?->name,
                'reviewed_at' => $item->reviewed_at?->toISOString(),
                'review_notes' => $item->review_notes,
            ];
        });

        $paginator->setCollection($transformed);

        $summary = [
            'total' => StockCount::count(),
            'draft' => StockCount::where('status', StockCount::STATUS_DRAFT)->count(),
            'submitted' => StockCount::where('status', StockCount::STATUS_SUBMITTED)->count(),
            'approved' => StockCount::where('status', StockCount::STATUS_APPROVED)->count(),
            'rejected' => StockCount::where('status', StockCount::STATUS_REJECTED)->count(),
        ];

        return Inertia::render('Admin/Inventory/StockCounts/Index', [
            'sessions' => $paginator,
            'summary' => $summary,
            'filters' => [
                'status' => $status,
            ],
            'canCreate' => $user->isSales() || $user->isOwner(),
        ]);
    }

    /**
     * Start a new draft stock count session.
     * Captures all eligible catalog products (active published products or any product holding on-hand stock).
     * Strictly enforces a visible fail-closed capacity limit to prevent silent truncation.
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (!$user || !$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            abort(403, 'Unauthorized: Only active Sales or Owner staff can start a stock count session.');
        }

        // Whole-catalog eligible products:
        // 1. All non-archived, published catalog products with inventory
        // 2. Any product (even if archived/unpublished) that currently holds physical on-hand stock > 0
        $eligibleQuery = Product::query()
            ->whereHas('inventory')
            ->where(function ($q) {
                $q->where(function ($sub) {
                    $sub->where('is_archived', false)
                        ->where('is_published', true);
                })->orWhereHas('inventory', function ($invQ) {
                    $invQ->where('on_hand', '>', 0);
                });
            })
            ->orderBy('name');

        $totalEligible = (clone $eligibleQuery)->count();

        // Safe bounded limit: 500 products per synchronous session. Fail closed with clear error if exceeded.
        if ($totalEligible > 500) {
            return back()->withErrors([
                'catalog' => "Cannot initialize whole-catalog stock count: the catalog contains {$totalEligible} eligible products, which exceeds the maximum supported single-session limit of 500. Please contact management to partition counts or archive zero-stock items."
            ]);
        }

        if ($totalEligible === 0) {
            return back()->withErrors([
                'catalog' => 'No eligible products with inventory records found to initialize a stock count session.'
            ]);
        }

        $count = $this->stockCountService->createDraftSession($user);

        $products = $eligibleQuery->get();
        foreach ($products as $prod) {
            $this->stockCountService->captureSnapshot($count, $prod);
        }

        return redirect()->route('admin.inventory.counts.show', $count->count_reference)
            ->with('success', "Stock count session {$count->count_reference} initialized with all {$products->count()} eligible catalog products.");
    }

    /**
     * Display the stock count session details, counting grid, and approval controls.
     */
    public function show(Request $request, StockCount $stockCount): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (!$user || !$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            abort(403, 'Unauthorized: Access to stock count session is restricted to active Owner and Sales staff.');
        }

        $stockCount->load([
            'createdByStaff',
            'reviewedByStaff',
            'items.product.category',
            'items.product.inventory',
        ]);

        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);
        $filterDiff = (string) $request->query('filter', 'all');

        $items = $stockCount->items->sortBy('product.name');

        $reservationWarningCount = 0;
        $perfectBalanceCount = 0;
        $discrepancyCount = 0;

        $mappedItems = $items->map(function (StockCountItem $item) use (&$reservationWarningCount, &$perfectBalanceCount, &$discrepancyCount) {
            $product = $item->product;
            $currentInv = $product?->inventory;

            $currentOnHand = $currentInv?->on_hand ?? 0;
            $currentReserved = $currentInv?->reserved ?? 0;
            $currentAvailable = $currentOnHand - $currentReserved;

            $projectedOnHand = $currentOnHand + $item->difference;
            $projectedAvailable = $projectedOnHand - $currentReserved;
            $reservationWarning = $projectedOnHand < $currentReserved;

            if ($reservationWarning) {
                $reservationWarningCount++;
            }

            if ($item->difference === 0) {
                $perfectBalanceCount++;
            } else {
                $discrepancyCount++;
            }

            $hasInterveningPhysicalMovement = false;
            if ($item->snapshot_captured_at !== null && $product !== null) {
                $hasInterveningPhysicalMovement = InventoryMovement::where('product_id', $product->id)
                    ->where('delta_on_hand', '!=', 0)
                    ->where('inventory_version', '>', $item->snapshot_version)
                    ->exists() || ($currentInv && $currentInv->on_hand !== $item->snapshot_on_hand);
            }

            return [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_name' => $product?->name ?? 'Unknown Product',
                'sku' => $product?->sku ?? '—',
                'category_name' => $product?->category?->name ?? 'Uncategorized',
                'snapshot_on_hand' => $item->snapshot_on_hand,
                'snapshot_reserved' => $item->snapshot_reserved,
                'snapshot_captured_at' => $item->snapshot_captured_at?->toISOString(),
                'counted_quantity' => $item->counted_quantity,
                'difference' => $item->difference,
                'reason_code' => $item->reason_code,
                'notes' => $item->notes,
                'current_on_hand' => $currentOnHand,
                'current_reserved' => $currentReserved,
                'current_available' => $currentAvailable,
                'projected_on_hand' => $projectedOnHand,
                'projected_available' => $projectedAvailable,
                'reservation_warning' => $reservationWarning,
                'has_intervening_movement' => $hasInterveningPhysicalMovement,
            ];
        });

        // Filter mapped items if search or difference filter is requested
        if ($search !== '') {
            $mappedItems = $mappedItems->filter(function ($item) use ($search) {
                return str_contains(mb_strtolower($item['product_name']), mb_strtolower($search))
                    || str_contains(mb_strtolower($item['sku']), mb_strtolower($search));
            });
        }

        if ($filterDiff === 'discrepancies') {
            $mappedItems = $mappedItems->filter(fn ($item) => $item['difference'] !== 0);
        } elseif ($filterDiff === 'balanced') {
            $mappedItems = $mappedItems->filter(fn ($item) => $item['difference'] === 0);
        } elseif ($filterDiff === 'warnings') {
            $mappedItems = $mappedItems->filter(fn ($item) => $item['reservation_warning']);
        }

        $canEdit = $stockCount->status === StockCount::STATUS_DRAFT && ($user->isSales() || $user->isOwner());
        $canSubmit = $stockCount->status === StockCount::STATUS_DRAFT && ($user->isSales() || $user->isOwner()) && $stockCount->items->isNotEmpty();
        $canApprove = $stockCount->status === StockCount::STATUS_SUBMITTED && $user->isOwner();
        $canReject = $stockCount->status === StockCount::STATUS_SUBMITTED && $user->isOwner();

        $reasonOptions = [
            ['value' => 'damaged_faulty', 'label' => 'Damaged or Faulty Units'],
            ['value' => 'stocktake_correction', 'label' => 'Physical Stocktake Correction'],
            ['value' => 'delivery_received', 'label' => 'Unrecorded Delivery Received'],
            ['value' => 'in_store_sale', 'label' => 'Unrecorded In-Store Sale'],
            ['value' => 'return_to_stock', 'label' => 'Customer Return to Stock'],
        ];

        return Inertia::render('Admin/Inventory/StockCounts/Show', [
            'stockCount' => [
                'id' => $stockCount->id,
                'count_reference' => $stockCount->count_reference,
                'status' => $stockCount->status,
                'created_by' => $stockCount->createdByStaff?->name ?? 'Staff',
                'created_at' => $stockCount->created_at?->toISOString(),
                'submitted_at' => $stockCount->submitted_at?->toISOString(),
                'reviewed_by' => $stockCount->reviewedByStaff?->name,
                'reviewed_at' => $stockCount->reviewed_at?->toISOString(),
                'review_notes' => $stockCount->review_notes,
            ],
            'items' => $mappedItems->values()->all(),
            'summary' => [
                'total_items' => $stockCount->items->count(),
                'perfect_balance_count' => $perfectBalanceCount,
                'discrepancy_count' => $discrepancyCount,
                'reservation_warning_count' => $reservationWarningCount,
            ],
            'filters' => [
                'search' => $search,
                'filter' => $filterDiff,
            ],
            'reasonOptions' => $reasonOptions,
            'canEdit' => $canEdit,
            'canSubmit' => $canSubmit,
            'canApprove' => $canApprove,
            'canReject' => $canReject,
        ]);
    }

    /**
     * Record physical counted quantity for an item.
     */
    public function recordItem(RecordStockCountItemRequest $request, StockCount $stockCount): RedirectResponse
    {
        try {
            $this->stockCountService->recordCountedQuantity(
                $stockCount,
                (int) $request->validated('product_id'),
                (int) $request->validated('counted_quantity'),
                $request->validated('reason_code'),
                $request->validated('notes')
            );

            return back()->with('success', 'Physical count recorded.');
        } catch (LogicException $e) {
            return back()->withErrors(['counted_quantity' => $e->getMessage()]);
        }
    }

    /**
     * Submit draft stock count session for Owner review.
     */
    public function submit(Request $request, StockCount $stockCount): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (!$user || !$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            abort(403, 'Unauthorized.');
        }

        try {
            $this->stockCountService->submitForReview($stockCount, $user);

            return back()->with('success', "Stock count session {$stockCount->count_reference} submitted for Owner review.");
        } catch (LogicException $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }
    }

    /**
     * Owner approval of stock count session.
     * Reconciles differences, logs ledger movements, updates on-hand stock.
     */
    public function approve(ApproveStockCountRequest $request, StockCount $stockCount): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $this->stockCountService->approveCount($user, $stockCount, $request->validated('review_notes'));

            return back()->with('success', "Stock count {$stockCount->count_reference} approved. Inventory reconciliation movements posted.");
        } catch (LogicException $e) {
            return back()->withErrors(['approval' => $e->getMessage()]);
        }
    }

    /**
     * Owner rejection of stock count session.
     * Does not alter inventory.
     */
    public function reject(RejectStockCountRequest $request, StockCount $stockCount): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $this->stockCountService->rejectCount($user, $stockCount, (string) $request->validated('reason'));

            return back()->with('success', "Stock count {$stockCount->count_reference} rejected. Inventory was not altered.");
        } catch (LogicException $e) {
            return back()->withErrors(['rejection' => $e->getMessage()]);
        }
    }
}

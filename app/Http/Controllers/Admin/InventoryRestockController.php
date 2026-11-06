<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ApproveRestockRequest;
use App\Http\Requests\Admin\RejectRestockRequest;
use App\Http\Requests\Admin\StoreImmediateRestockRequest;
use App\Http\Requests\Admin\StorePendingRestockRequest;
use App\Models\Product;
use App\Models\StockIn;
use App\Models\User;
use App\Services\PhysicalInventoryService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use LogicException;

class InventoryRestockController extends Controller
{
    public function __construct(
        protected PhysicalInventoryService $inventoryService
    ) {}

    /**
     * Owner-entered immediate stock receipt.
     * Credits on-hand balance immediately and logs physical movement.
     * Includes short-window deduplication guard for rapid double-submissions with identical delivery references.
     */
    public function storeImmediate(StoreImmediateRestockRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $productId = (int) $request->validated('product_id');
        $quantity = (int) $request->validated('quantity');
        $deliveryRef = $request->validated('delivery_reference');

        // Short-window deduplication guard (prevents rapid double-clicks/resubmissions with same delivery reference)
        if (!empty($deliveryRef)) {
            $recentDuplicate = StockIn::where('product_id', $productId)
                ->where('delivery_reference', $deliveryRef)
                ->where('quantity_received', $quantity)
                ->where('created_by_staff_id', $user->id)
                ->where('created_at', '>=', now()->subSeconds(60))
                ->first();

            if ($recentDuplicate) {
                return back()->withErrors([
                    'delivery_reference' => "Duplicate submission detected: delivery reference '{$deliveryRef}' was already recorded ({$recentDuplicate->reference}) within the last minute. Duplicate credit blocked."
                ]);
            }
        }

        $costNaira = $request->validated('supplier_cost_naira');
        $costKobo = null;
        if ($costNaira !== null && trim((string) $costNaira) !== '') {
            $costKobo = Money::fromNaira((string) $costNaira)->getKobo();
        }

        try {
            $stockIn = $this->inventoryService->receiveImmediateStock(
                $user,
                $productId,
                $quantity,
                $costKobo,
                $request->validated('supplier_name'),
                $deliveryRef,
                $request->validated('notes')
            );

            return back()->with(
                'success',
                "Immediate stock receipt recorded ({$stockIn->reference}): +{$stockIn->quantity_received} units credited to on-hand balance."
            );
        } catch (LogicException $e) {
            return back()->withErrors(['quantity' => $e->getMessage()]);
        }
    }

    /**
     * Sales or Owner recorded pending restock delivery.
     * Queues receipt for Owner review without crediting inventory.
     */
    public function storePending(StorePendingRestockRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $stockIn = $this->inventoryService->recordPendingRestock(
                $user,
                (int) $request->validated('product_id'),
                (int) $request->validated('quantity'),
                $request->validated('supplier_name'),
                $request->validated('delivery_reference'),
                $request->validated('notes')
            );

            return back()->with(
                'success',
                "Incoming delivery recorded ({$stockIn->reference}) and queued for Owner review."
            );
        } catch (LogicException $e) {
            return back()->withErrors(['quantity' => $e->getMessage()]);
        }
    }

    /**
     * Display the restock deliveries queue.
     * Authorized for Owner and Sales staff.
     */
    public function queue(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (!$user || !$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            abort(403, 'Unauthorized: Access to restock delivery queue is restricted to active Owner and Sales staff.');
        }

        $status = (string) $request->query('status', 'all');
        if (!in_array($status, ['all', StockIn::STATUS_PENDING, StockIn::STATUS_APPROVED, StockIn::STATUS_REJECTED], true)) {
            $status = 'all';
        }

        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);

        $query = StockIn::with(['product', 'createdByStaff', 'approvedByStaff'])
            ->orderBy('created_at', 'desc');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escapedSearch) {
                $q->where('reference', 'like', "%{$escapedSearch}%")
                    ->orWhere('supplier_name', 'like', "%{$escapedSearch}%")
                    ->orWhere('delivery_reference', 'like', "%{$escapedSearch}%")
                    ->orWhereHas('product', function ($sub) use ($escapedSearch) {
                        $sub->where('name', 'like', "%{$escapedSearch}%")
                            ->orWhere('sku', 'like', "%{$escapedSearch}%");
                    });
            });
        }

        $paginator = $query->paginate(15)->withQueryString();

        $isOwner = $user->isOwner();

        $transformed = $paginator->getCollection()->map(function (StockIn $item) use ($isOwner) {
            return [
                'id' => $item->id,
                'reference' => $item->reference,
                'product_id' => $item->product_id,
                'product_name' => $item->product?->name ?? 'Unknown Product',
                'product_sku' => $item->product?->sku ?? '—',
                'quantity_received' => $item->quantity_received,
                'supplier_name' => $item->supplier_name ?? '—',
                'delivery_reference' => $item->delivery_reference ?? '—',
                'status' => $item->status,
                'created_by' => $item->createdByStaff?->name ?? 'Staff',
                'approved_by' => $item->approvedByStaff?->name,
                'approved_at' => $item->approved_at?->toISOString(),
                'created_at' => $item->created_at?->toISOString(),
                'notes' => $item->notes,
                'supplier_cost_formatted' => ($isOwner && $item->supplier_cost_kobo !== null)
                    ? Money::fromKobo($item->supplier_cost_kobo)->formatted()
                    : null,
            ];
        });

        $paginator->setCollection($transformed);

        $summary = [
            'total' => StockIn::count(),
            'pending' => StockIn::where('status', StockIn::STATUS_PENDING)->count(),
            'approved' => StockIn::where('status', StockIn::STATUS_APPROVED)->count(),
            'rejected' => StockIn::where('status', StockIn::STATUS_REJECTED)->count(),
        ];

        return Inertia::render('Admin/Inventory/RestockQueue', [
            'deliveries' => $paginator,
            'summary' => $summary,
            'filters' => [
                'status' => $status,
                'search' => $search,
            ],
            'canApprove' => $isOwner,
        ]);
    }

    /**
     * Owner approval of pending restock delivery.
     * Atomically credits on-hand inventory and marks approved.
     */
    public function approve(ApproveRestockRequest $request, StockIn $stockIn): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $this->inventoryService->approveRestock($user, $stockIn, $request->validated('notes'));

            return back()->with(
                'success',
                "Delivery {$stockIn->reference} approved. +{$stockIn->quantity_received} units credited to on-hand inventory."
            );
        } catch (LogicException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }
    }

    /**
     * Owner rejection of pending restock delivery.
     * Leaves inventory untouched and records rejection reason.
     */
    public function reject(RejectRestockRequest $request, StockIn $stockIn): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $this->inventoryService->rejectRestock($user, $stockIn, (string) $request->validated('reason'));

            return back()->with(
                'success',
                "Delivery {$stockIn->reference} rejected. Inventory was not credited."
            );
        } catch (LogicException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }
    }
}

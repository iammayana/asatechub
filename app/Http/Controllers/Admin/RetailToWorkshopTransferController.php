<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Services\CreateRetailTransferRequest;
use App\Models\Product;
use App\Models\RetailToWorkshopTransfer;
use App\Models\WorkshopPart;
use App\Services\Services\RetailToWorkshopTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RetailToWorkshopTransferController extends Controller
{
    public function __construct(
        protected RetailToWorkshopTransferService $transferService
    ) {}

    /**
     * Display retail-to-workshop stock transfers log and approval queue.
     */
    public function index(Request $request): Response
    {
        $transfers = RetailToWorkshopTransfer::with([
            'product:id,name,sku',
            'workshopPart:id,name,part_number',
            'initiatedBy:id,name',
            'approvedBy:id,name',
        ])
        ->latest('id')
        ->paginate(25);

        // Fetch products with positive available stock for the transfer form
        $availableProducts = Product::with('inventory')
            ->whereHas('inventory', fn ($q) => $q->whereRaw('on_hand > reserved'))
            ->get(['id', 'name', 'sku'])
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => $p->sku,
                'available' => $p->inventory ? max(0, $p->inventory->on_hand - $p->inventory->reserved) : 0,
            ]);

        $workshopParts = WorkshopPart::where('is_active', true)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'part_number']);

        return Inertia::render('Admin/Workshop/StockTransfers', [
            'transfers' => $transfers,
            'products' => $availableProducts,
            'workshopParts' => $workshopParts,
            'isOwner' => (bool) $request->user()?->isOwner(),
        ]);
    }

    /**
     * Initiate a new retail-to-workshop transfer request.
     */
    public function store(CreateRetailTransferRequest $request): RedirectResponse
    {
        $transfer = $this->transferService->createTransferRequest(
            $request->user(),
            $request->validated()
        );

        return redirect()->back()->with('success', "Transfer request {$transfer->reference} created and submitted for Owner approval.");
    }

    /**
     * Approve a pending transfer (Owner-only).
     */
    public function approve(Request $request, int $transfer): RedirectResponse
    {
        $this->transferService->approveTransfer($request->user(), $transfer);

        return redirect()->back()->with('success', "Transfer successfully approved and inventory credited to workshop.");
    }

    /**
     * Reject a pending transfer (Owner-only).
     */
    public function reject(Request $request, int $transfer): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ]);

        $this->transferService->rejectTransfer(
            $request->user(),
            $transfer,
            $validated['rejection_reason']
        );

        return redirect()->back()->with('success', "Transfer rejected.");
    }

    /**
     * Reverse an approved transfer (Owner-only).
     */
    public function reverse(Request $request, int $transfer): RedirectResponse
    {
        $validated = $request->validate([
            'reversal_reason' => ['required', 'string', 'max:500'],
        ]);

        $this->transferService->reverseTransfer(
            $request->user(),
            $transfer,
            $validated['reversal_reason']
        );

        return redirect()->back()->with('success', "Transfer reversed and compensating movements recorded.");
    }
}

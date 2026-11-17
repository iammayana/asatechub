<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Services\StoreWorkshopPartRequest;
use App\Models\WorkshopPart;
use App\Services\Services\WorkshopPartsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class WorkshopPartsController extends Controller
{
    public function __construct(
        protected WorkshopPartsService $workshopPartsService
    ) {}

    /**
     * Display the workshop parts catalog and stock levels.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'category' => $request->query('category'),
            'search' => $request->query('search'),
            'low_stock_only' => $request->boolean('low_stock_only'),
        ];

        $parts = $this->workshopPartsService->listParts($filters, $request->user());

        return Inertia::render('Admin/Workshop/PartsCatalog', [
            'parts' => $parts,
            'categories' => WorkshopPart::CATEGORIES,
            'filters' => $filters,
            'isOwner' => (bool) $request->user()?->isOwner(),
            'canManageThresholds' => (bool) $request->user()?->isOwner(),
        ]);
    }

    /**
     * Store a new workshop part in the catalog.
     */
    public function store(StoreWorkshopPartRequest $request): RedirectResponse
    {
        $part = $this->workshopPartsService->createPart($request->user(), $request->validated());

        return redirect()->back()->with('success', "Workshop part '{$part->name}' ({$part->part_number}) successfully created.");
    }

    /**
     * Update an existing workshop part in the catalog.
     */
    public function update(StoreWorkshopPartRequest $request, WorkshopPart $part): RedirectResponse
    {
        $this->workshopPartsService->updatePart($request->user(), $part, $request->validated());

        return redirect()->back()->with('success', "Workshop part '{$part->name}' updated successfully.");
    }

    /**
     * Update low-stock threshold (Owner-only per POL-3.3-02).
     */
    public function updateThreshold(Request $request, WorkshopPart $part): RedirectResponse
    {
        $validated = $request->validate([
            'low_stock_threshold' => ['required', 'integer', 'min:0'],
        ]);

        $this->workshopPartsService->updateThreshold(
            $request->user(),
            $part,
            (int) $validated['low_stock_threshold']
        );

        return redirect()->back()->with('success', "Threshold for '{$part->name}' updated to {$validated['low_stock_threshold']} units.");
    }
}

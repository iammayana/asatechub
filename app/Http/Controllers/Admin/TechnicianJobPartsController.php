<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Services\RequestJobPartRequest;
use App\Models\ServiceJob;
use App\Models\ServiceJobPart;
use App\Services\Services\ServiceJobPartsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TechnicianJobPartsController extends Controller
{
    public function __construct(
        protected ServiceJobPartsService $jobPartsService
    ) {}

    /**
     * Technician requests a replacement component for an assigned job.
     */
    public function requestPart(RequestJobPartRequest $request, ServiceJob $job): RedirectResponse
    {
        $part = $this->jobPartsService->requestPart(
            $request->user(),
            $job,
            $request->validated()
        );

        return redirect()->back()->with('success', "Part request for '{$part->part_name}' submitted successfully.");
    }

    /**
     * Technician marks an allocated or received part as fitted into customer hardware.
     */
    public function markFitted(Request $request, ServiceJob $job, ServiceJobPart $part): RedirectResponse
    {
        $validated = $request->validate([
            'quantity' => ['nullable', 'integer', 'min:1'],
        ]);

        $quantity = (int) ($validated['quantity'] ?? 1);

        $this->jobPartsService->markPartFitted(
            $request->user(),
            $job,
            $part,
            $quantity
        );

        return redirect()->back()->with('success', "Part '{$part->part_name}' marked as fitted.");
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Services\OrderJobPartRequest;
use App\Http\Requests\Services\ReceiveJobPartRequest;
use App\Models\ServiceJob;
use App\Models\ServiceJobPart;
use App\Services\Services\ServiceJobPartsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ServiceJobPartsController extends Controller
{
    public function __construct(
        protected ServiceJobPartsService $jobPartsService
    ) {}

    /**
     * Allocate a stocked workshop part to a service job.
     */
    public function allocateStockedPart(Request $request, ServiceJob $job, ServiceJobPart $part): RedirectResponse
    {
        $validated = $request->validate([
            'workshop_part_id' => ['required', 'integer', 'exists:workshop_parts,id'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);

        $this->jobPartsService->allocateStockedPart(
            $request->user(),
            $job,
            $part,
            (int) $validated['workshop_part_id'],
            (int) $validated['quantity']
        );

        return redirect()->back()->with('success', "Stock allocated successfully to job {$job->reference}.");
    }

    /**
     * Record an external supplier purchase order.
     */
    public function recordOrder(OrderJobPartRequest $request, ServiceJob $job, ServiceJobPart $part): RedirectResponse
    {
        $this->jobPartsService->recordSupplierOrder(
            $request->user(),
            $job,
            $part,
            $request->validated()
        );

        return redirect()->back()->with('success', "Supplier order recorded for part '{$part->part_name}'.");
    }

    /**
     * Record physical receiving inspection (POL-3.3-01).
     */
    public function recordReceipt(ReceiveJobPartRequest $request, ServiceJob $job, ServiceJobPart $part): RedirectResponse
    {
        $this->jobPartsService->recordReceivingInspection(
            $request->user(),
            $part,
            $request->validated()
        );

        return redirect()->back()->with('success', "Receiving inspection recorded for part '{$part->part_name}'.");
    }

    /**
     * Remove / cancel a part requirement.
     */
    public function removePart(Request $request, ServiceJob $job, ServiceJobPart $part): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $this->jobPartsService->removePart(
            $request->user(),
            $job,
            $part,
            $validated['reason']
        );

        return redirect()->back()->with('success', "Part requirement '{$part->part_name}' removed from job {$job->reference}.");
    }
}

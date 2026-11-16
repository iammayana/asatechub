<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ServiceEstimate;
use App\Models\ServiceJob;
use App\Services\Services\ServiceEstimateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ServiceEstimateController extends Controller
{
    public function __construct(
        protected ServiceEstimateService $estimateService
    ) {}

    /**
     * Review and send a draft estimate to the customer.
     * Authorized for Owner and Sales staff only. Technicians denied (403).
     */
    public function send(string $reference, int $estimateId, Request $request): RedirectResponse
    {
        $user = $request->user();

        if (!$user->isOwner() && !$user->isSales()) {
            abort(403, 'Technicians are not authorized to dispatch estimates to customers.');
        }

        $job = ServiceJob::where('reference', $reference)->firstOrFail();
        $estimate = ServiceEstimate::where('service_job_id', $job->id)
            ->where('id', $estimateId)
            ->firstOrFail();

        $this->estimateService->sendEstimate($estimate, $user);

        return redirect()->back()
            ->with('success', "Estimate v{$estimate->version} sent to customer ({$job->customer_email}).");
    }
}

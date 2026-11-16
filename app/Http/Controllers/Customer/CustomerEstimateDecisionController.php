<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Services\CustomerEstimateDecisionRequest;
use App\Services\Services\ServiceEstimateService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CustomerEstimateDecisionController extends Controller
{
    public function __construct(
        protected ServiceEstimateService $estimateService
    ) {}

    /**
     * Display the secure customer estimate review portal using the raw URL token.
     */
    public function show(string $rawToken): Response
    {
        $estimate = $this->estimateService->getEstimateByRawToken($rawToken);

        if (!$estimate) {
            abort(404, 'Invalid or expired estimate decision link.');
        }

        $job = $estimate->serviceJob;
        $job->load([
            'intake:id,service_job_id,disclosed_fee_kobo,policy_text_snapshot,consent_method',
            'feeAssessments' => fn ($q) => $q->latest('id'),
        ]);

        return Inertia::render('Services/CustomerEstimateReview', [
            'estimate' => $estimate,
            'job' => $job,
            'items' => $estimate->items,
            'rawToken' => $rawToken,
            'isDecided' => $estimate->isDecided(),
            'isExpired' => $estimate->isExpired(),
        ]);
    }

    /**
     * Process the customer's binding decision (Approve or Decline) with replay protection.
     */
    public function decide(string $rawToken, CustomerEstimateDecisionRequest $request): RedirectResponse
    {
        $decision = $request->input('decision');
        $metadata = [
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ];

        if ($decision === 'approve') {
            $this->estimateService->approveEstimate($rawToken, $metadata);

            return redirect()->back()
                ->with('success', 'Estimate approved successfully! ASATECHUB technicians have been authorized to proceed with repair.');
        }

        $reason = $request->input('decline_reason');
        $this->estimateService->declineEstimate($rawToken, $reason, $metadata);

        return redirect()->back()
            ->with('notice', 'Estimate declined. Repair work has stopped.');
    }
}

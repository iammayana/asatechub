<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Services\OwnerFeeWaiverRequest;
use App\Models\ServiceFeeAssessment;
use App\Models\ServiceJob;
use App\Services\Services\ServiceFeeAssessmentService;
use Illuminate\Http\RedirectResponse;

class ServiceFeeWaiverController extends Controller
{
    public function __construct(
        protected ServiceFeeAssessmentService $feeAssessmentService
    ) {}

    /**
     * Authorize an Owner fee waiver for a diagnostic fee assessment.
     * Strictly restricted to Owner (Sales and Technicians 403).
     */
    public function waive(string $reference, int $assessmentId, OwnerFeeWaiverRequest $request): RedirectResponse
    {
        $owner = $request->user();

        if (!$owner->isOwner()) {
            abort(403, 'Unauthorized: Only the Owner can waive diagnostic fee obligations.');
        }

        $job = ServiceJob::where('reference', $reference)->firstOrFail();
        $assessment = ServiceFeeAssessment::where('service_job_id', $job->id)
            ->where('id', $assessmentId)
            ->firstOrFail();

        $this->feeAssessmentService->waiveFee($assessment, $request->input('waiver_reason'), $owner);

        return redirect()->back()
            ->with('success', "Diagnostic fee waived by Owner. Job moved to awaiting collection.");
    }
}

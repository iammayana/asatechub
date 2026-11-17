<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Services\ExecuteServiceHandoverRequest;
use App\Http\Requests\Services\LostCodeHandoverOverrideRequest;
use App\Http\Requests\Services\VerifyCollectionCodeRequest;
use App\Models\ServiceHandover;
use App\Models\ServiceJob;
use App\Models\ServiceReceipt;
use App\Services\Services\ServiceCollectionCodeService;
use App\Services\Services\ServiceHandoverService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ServiceHandoverController extends Controller
{
    public function __construct(
        protected ServiceCollectionCodeService $codeService,
        protected ServiceHandoverService $handoverService
    ) {}

    /**
     * Show the counter device handover and custody release screen.
     */
    public function show(string $reference, Request $request): Response
    {
        $user = $request->user();
        if (!$user || (!$user->hasRole('owner') && !$user->hasRole('sales'))) {
            throw new AuthorizationException('Only Owner or Sales staff can access the service handover counter.');
        }

        $job = ServiceJob::where('reference', $reference)
            ->with([
                'customer',
                'intake',
                'currentEstimate',
                'parts',
                'receipts' => fn ($q) => $q->where('status', ServiceReceipt::STATUS_ISSUED),
                'latestReceipt',
                'activeCollectionCode',
                'latestHandover.warranty',
            ])
            ->firstOrFail();

        $activeReceipt = $job->latestReceipt;
        $payableKobo = $job->approvedEstimateTotalKobo();
        $appliedKobo = $job->totalAppliedPaymentsKobo();
        $outstandingKobo = $job->outstandingBalanceKobo();
        $excessKobo = $job->totalExcessLiabilityKobo();
        $isFullyPaid = $job->isFullyPaid();
        $hasIssuedReceipt = $job->receipts()->where('status', ServiceReceipt::STATUS_ISSUED)->exists();

        return Inertia::render('Admin/Services/Handover', [
            'job' => [
                'id' => $job->id,
                'reference' => $job->reference,
                'status' => $job->status,
                'customer_name' => $job->customer_name,
                'customer_phone' => $job->customer_phone,
                'customer_email' => $job->customer_email,
                'category' => $job->category,
                'device_brand' => $job->device_brand,
                'device_model' => $job->device_model,
                'serial_number' => $job->serial_number,
                'reported_fault' => $job->reported_fault,
                'accessories_included' => $job->accessories_included,
                'intake_condition_notes' => $job->intake?->physical_condition_notes,
                'has_collection_hold' => (bool) $job->has_collection_hold,
                'collection_hold_reason' => $job->collection_hold_reason,
                'payable_kobo' => $payableKobo,
                'applied_kobo' => $appliedKobo,
                'outstanding_kobo' => $outstandingKobo,
                'excess_kobo' => $excessKobo,
                'financial_settlement_status' => $job->financial_settlement_status,
                'is_fully_paid' => $isFullyPaid,
                'has_issued_receipt' => $hasIssuedReceipt,
                'receipt_reference' => $activeReceipt?->receipt_reference,
                'can_be_handed_over' => $job->canBeHandedOver(),
                'active_code_exists' => $job->activeCollectionCode !== null,
                'handover' => $job->latestHandover ? [
                    'id' => $job->latestHandover->id,
                    'collector_name' => $job->latestHandover->collector_name,
                    'collector_type' => $job->latestHandover->collector_type,
                    'released_at' => $job->latestHandover->released_at?->toIso8601String(),
                    'warranty_reference' => $job->latestHandover->warranty?->warranty_reference,
                    'warranty_expires_at' => $job->latestHandover->warranty?->formattedExpiresAt(),
                ] : null,
            ],
            'allowedIdTypes' => ServiceHandover::ALLOWED_ID_TYPES,
            'isOwner' => $user->hasRole('owner'),
        ]);
    }

    /**
     * Non-consuming counter verification check for the 6-character collection code.
     */
    public function verifyCode(string $reference, VerifyCollectionCodeRequest $request): JsonResponse
    {
        $job = ServiceJob::where('reference', $reference)->firstOrFail();
        $rawCode = (string) $request->input('collection_code');

        $result = $this->codeService->validateCode($job, $rawCode);

        return response()->json($result);
    }

    /**
     * Atomic execution of device handover, code consumption, and warranty activation.
     */
    public function executeHandover(string $reference, ExecuteServiceHandoverRequest $request): RedirectResponse
    {
        $job = ServiceJob::where('reference', $reference)->firstOrFail();
        $handover = $this->handoverService->executeHandover($job->id, $request->validated(), $request->user());

        $warrantyRef = $handover->warranty?->warranty_reference ?? 'WAR-PENDING';

        return redirect()->route('admin.services.handover.show', ['reference' => $job->reference])
            ->with('success', "Device successfully handed over to {$handover->collector_name}. 30-day warranty activated ({$warrantyRef}).");
    }

    /**
     * Owner-only fail-safe lost-code override handover.
     */
    public function overrideLostCode(string $reference, LostCodeHandoverOverrideRequest $request): RedirectResponse
    {
        $job = ServiceJob::where('reference', $reference)->firstOrFail();
        $payload = array_merge($request->validated(), ['is_owner_override' => true]);

        $handover = $this->handoverService->executeHandover($job->id, $payload, $request->user());

        $warrantyRef = $handover->warranty?->warranty_reference ?? 'WAR-PENDING';

        return redirect()->route('admin.services.handover.show', ['reference' => $job->reference])
            ->with('success', "Device released under Owner override to {$handover->collector_name}. 30-day warranty activated ({$warrantyRef}).");
    }

    /**
     * Toggle administrative collection hold.
     */
    public function toggleHold(string $reference, Request $request): RedirectResponse
    {
        $job = ServiceJob::where('reference', $reference)->firstOrFail();
        $hold = (bool) $request->input('hold');
        $reason = $request->input('reason') ? (string) $request->input('reason') : null;

        $this->handoverService->toggleHold($job, $hold, $reason, $request->user());

        $msg = $hold ? 'Administrative collection hold placed.' : 'Administrative collection hold lifted.';
        return redirect()->route('admin.services.handover.show', ['reference' => $job->reference])
            ->with('success', $msg);
    }

    /**
     * Reissue a fresh collection code for an expired or invalidated case.
     */
    public function reissueCode(string $reference, Request $request): RedirectResponse
    {
        $request->validate([
            'reason' => ['required', 'string', 'max:255'],
        ]);

        $job = ServiceJob::where('reference', $reference)->firstOrFail();
        $this->codeService->reissueCode($job, $request->user(), (string) $request->input('reason'));

        return redirect()->route('admin.services.handover.show', ['reference' => $job->reference])
            ->with('success', 'A fresh single-use collection verification code has been generated and dispatched to the customer.');
    }
}

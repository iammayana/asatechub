<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Services\SubmitServicePaymentEvidenceRequest;
use App\Models\LaunchSetting;
use App\Models\ServiceJob;
use App\Models\ServicePaymentEvidence;
use App\Models\ServiceReceipt;
use App\Services\Services\ServicePaymentEvidenceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServicePaymentController extends Controller
{
    public function __construct(
        protected ServicePaymentEvidenceService $evidenceService
    ) {}

    /**
     * Render customer payment screen.
     */
    public function pay(Request $request, ServiceJob $serviceJob): Response
    {
        $this->authorizeCustomerAccess($request, $serviceJob);

        $serviceJob->load(['currentEstimate.items', 'latestPaymentEvidence', 'payments']);

        $bankDetails = [
            'bank_name' => LaunchSetting::get('bank_name') ?? 'ASATECHUB Bank',
            'account_name' => LaunchSetting::get('account_name') ?? 'ASATECHUB ENTERPRISE',
            'account_number' => LaunchSetting::get('account_number') ?? '0000000000',
        ];

        return Inertia::render('Services/Pay', [
            'job' => [
                'id' => $serviceJob->id,
                'reference' => $serviceJob->reference,
                'category' => $serviceJob->category,
                'device_brand' => $serviceJob->device_brand,
                'device_model' => $serviceJob->device_model,
                'status' => $serviceJob->status,
                'financial_settlement_status' => $serviceJob->financial_settlement_status,
                'evidence_review_status' => $serviceJob->evidence_review_status,
                'paid_amount_kobo' => $serviceJob->paid_amount_kobo,
                'payable_total_kobo' => $serviceJob->approvedEstimateTotalKobo(),
                'outstanding_balance_kobo' => $serviceJob->outstandingBalanceKobo(),
                'excess_liability_kobo' => $serviceJob->totalExcessLiabilityKobo(),
                'is_fully_paid' => $serviceJob->isFullyPaid(),
                'customer_name' => $serviceJob->customer_name,
                'customer_email' => $serviceJob->customer_email,
                'customer_phone' => $serviceJob->customer_phone,
            ],
            'estimate' => $serviceJob->currentEstimate ? [
                'version' => $serviceJob->currentEstimate->version,
                'status' => $serviceJob->currentEstimate->status,
                'labor_cost_kobo' => $serviceJob->currentEstimate->labor_cost_kobo,
                'parts_cost_kobo' => $serviceJob->currentEstimate->parts_cost_kobo,
                'total_kobo' => $serviceJob->currentEstimate->total_kobo,
                'items' => $serviceJob->currentEstimate->items,
            ] : null,
            'bankDetails' => $bankDetails,
            'latestEvidence' => $serviceJob->latestPaymentEvidence,
        ]);
    }

    /**
     * Customer submits proof of bank transfer.
     */
    public function submitEvidence(SubmitServicePaymentEvidenceRequest $request, ServiceJob $serviceJob): RedirectResponse
    {
        $this->authorizeCustomerAccess($request, $serviceJob);

        $this->evidenceService->submitEvidence(
            job: $serviceJob,
            file: $request->file('receipt_file'),
            data: $request->validated(),
            customer: $request->user()
        );

        return redirect()->route('services.pay', $serviceJob->reference)->with('success', 'Payment evidence submitted successfully. ASATECHUB staff will independently verify funds before releasing your device.');
    }

    /**
     * Download payment evidence document securely.
     */
    public function downloadEvidence(Request $request, ServiceJob $serviceJob, ServicePaymentEvidence $evidence): StreamedResponse
    {
        $isGuestVerified = $this->isGuestVerified($request, $serviceJob);

        return $this->evidenceService->getEvidenceFileStream(
            job: $serviceJob,
            evidence: $evidence,
            actor: $request->user(),
            isGuestVerified: $isGuestVerified
        );
    }

    /**
     * Render official paid receipt view.
     */
    public function viewReceipt(Request $request, ServiceJob $serviceJob): Response
    {
        $this->authorizeCustomerAccess($request, $serviceJob);

        $receipt = ServiceReceipt::where('service_job_id', $serviceJob->id)
            ->where('status', ServiceReceipt::STATUS_ISSUED)
            ->latest('id')
            ->first();

        if (!$receipt) {
            abort(404, 'No active official receipt has been issued for this service job.');
        }

        return Inertia::render('Services/Receipt', [
            'job' => [
                'reference' => $serviceJob->reference,
                'device_brand' => $serviceJob->device_brand,
                'device_model' => $serviceJob->device_model,
                'serial_number' => $serviceJob->serial_number,
                'status' => $serviceJob->status,
            ],
            'receipt' => [
                'receipt_number' => $receipt->receipt_number,
                'issued_at' => $receipt->issued_at->toIso8601String(),
                'customer_name' => $receipt->customer_name,
                'customer_phone' => $receipt->customer_phone,
                'customer_email' => $receipt->customer_email,
                'amount_paid_kobo' => $receipt->amount_paid_kobo,
                'total_service_amount_kobo' => $receipt->total_service_amount_kobo,
                'balance_remaining_kobo' => $receipt->balance_remaining_kobo,
                'fitted_parts_snapshot' => $receipt->fitted_parts_snapshot,
                'services_rendered_snapshot' => $receipt->services_rendered_snapshot,
                'payment_methods_summary' => $receipt->payment_methods_summary,
                'excess_credit_note' => $receipt->excess_credit_note,
                'status' => $receipt->status,
            ],
        ]);
    }

    private function authorizeCustomerAccess(Request $request, ServiceJob $serviceJob): void
    {
        $user = $request->user();
        if ($user) {
            if ($user->hasRole('owner') || $user->hasRole('sales')) {
                return;
            }

            if ($serviceJob->customer_id === $user->id) {
                return;
            }
        }

        if ($this->isGuestVerified($request, $serviceJob)) {
            return;
        }

        abort(403, 'Unauthorized access to service payment screen.');
    }

    private function isGuestVerified(Request $request, ServiceJob $serviceJob): bool
    {
        $verifiedRef = $request->session()->get('service_guest_auth');
        return $verifiedRef === $serviceJob->reference;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Services\RejectServicePaymentEvidenceRequest;
use App\Http\Requests\Services\VerifyServicePaymentRequest;
use App\Models\LaunchSetting;
use App\Models\ServiceJob;
use App\Models\ServicePayment;
use App\Models\ServicePaymentEvidence;
use App\Services\Services\ServicePaymentEvidenceService;
use App\Services\Services\ServicePaymentVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServicePaymentVerificationController extends Controller
{
    public function __construct(
        protected ServicePaymentVerificationService $verificationService,
        protected ServicePaymentEvidenceService $evidenceService
    ) {}

    /**
     * Admin Service Payments Queue & Ledger.
     */
    public function index(Request $request): Response
    {
        $this->authorizeStaffAccess($request);

        $tab = $request->query('tab', 'queue');

        $configuredBank = [
            'bank_name' => LaunchSetting::get('bank_name') ?? 'ASATECHUB Bank',
            'account_name' => LaunchSetting::get('account_name') ?? 'ASATECHUB ENTERPRISE',
            'account_number' => LaunchSetting::get('account_number') ?? '0000000000',
        ];

        if ($tab === 'queue') {
            $pendingEvidence = ServicePaymentEvidence::where('review_status', ServicePaymentEvidence::STATUS_PENDING)
                ->with(['job.currentEstimate', 'job.customer'])
                ->orderBy('created_at', 'asc')
                ->paginate(15);

            return Inertia::render('Admin/Services/Payments/VerificationQueue', [
                'pendingEvidence' => $pendingEvidence,
                'configuredBank' => $configuredBank,
                'currentTab' => 'queue',
            ]);
        }

        $query = ServicePayment::with(['job', 'staff', 'evidence']);

        if ($tab === 'excess') {
            $query->where('excess_amount_kobo', '>', 0);
        }

        $payments = $query->orderByDesc('verified_at')->paginate(20);

        return Inertia::render('Admin/Services/Payments/Ledger', [
            'payments' => $payments,
            'configuredBank' => $configuredBank,
            'currentTab' => $tab,
        ]);
    }

    /**
     * Staff verifies payment transfer against official bank statements.
     */
    public function verify(VerifyServicePaymentRequest $request, ServiceJob $serviceJob): RedirectResponse
    {
        $this->authorizeStaffAccess($request);

        $this->verificationService->verifyPayment(
            serviceJobId: $serviceJob->id,
            data: $request->validated(),
            staff: $request->user()
        );

        return redirect()->back()->with('success', 'Bank payment verified successfully. Settlement ledger and job status updated.');
    }

    /**
     * Staff rejects submitted payment evidence.
     */
    public function reject(RejectServicePaymentEvidenceRequest $request, ServiceJob $serviceJob, ServicePaymentEvidence $evidence): RedirectResponse
    {
        $this->authorizeStaffAccess($request);

        $this->verificationService->rejectEvidence(
            serviceJobId: $serviceJob->id,
            evidenceId: $evidence->id,
            data: $request->validated(),
            staff: $request->user()
        );

        return redirect()->back()->with('success', 'Payment evidence was rejected. Customer may resubmit valid proof.');
    }

    /**
     * Owner reverses a previously verified payment.
     */
    public function reverse(Request $request, ServicePayment $payment): RedirectResponse
    {
        $user = $request->user();
        if (!$user->hasRole('owner')) {
            abort(403, 'Unauthorized. Only an Owner may reverse verified financial transactions.');
        }

        $validated = $request->validate([
            'reversal_reason' => ['required', 'string', 'max:1000'],
        ]);

        $this->verificationService->reversePayment(
            paymentId: $payment->id,
            reason: $validated['reversal_reason'],
            owner: $user
        );

        return redirect()->back()->with('success', 'Verified payment reversed. Bank claim permanently locked; receipt voided.');
    }

    /**
     * Owner records external bank refund payout for excess customer liability.
     */
    public function recordExternalRefund(Request $request, ServicePayment $payment): RedirectResponse
    {
        $user = $request->user();
        if (!$user->hasRole('owner')) {
            abort(403, 'Unauthorized. Only an Owner may record external refund payouts.');
        }

        $validated = $request->validate([
            'refund_tx_id' => ['required', 'string', 'max:100'],
            'refund_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->verificationService->recordExternalRefund(
            paymentId: $payment->id,
            data: $validated,
            owner: $user
        );

        return redirect()->back()->with('success', 'External refund payout recorded successfully.');
    }

    /**
     * Authorized staff download of customer payment evidence.
     */
    public function downloadEvidence(Request $request, ServiceJob $serviceJob, ServicePaymentEvidence $evidence): StreamedResponse
    {
        $this->authorizeStaffAccess($request);

        return $this->evidenceService->getEvidenceFileStream(
            job: $serviceJob,
            evidence: $evidence,
            actor: $request->user(),
            isGuestVerified: false
        );
    }

    private function authorizeStaffAccess(Request $request): void
    {
        $user = $request->user();
        if (!$user || (!$user->hasRole('owner') && !$user->hasRole('sales'))) {
            abort(403, 'Unauthorized. Only Owner or authorized Sales staff may access service payments.');
        }
    }
}

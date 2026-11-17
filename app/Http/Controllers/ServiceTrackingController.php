<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\VerifyServiceTrackingRequest;
use App\Models\ServiceJob;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ServiceTrackingController extends Controller
{
    /**
     * Show the public service tracking lookup screen.
     */
    public function lookup(Request $request): Response
    {
        return Inertia::render('Services/Track', [
            'initialReference' => $request->query('ref', ''),
            'verifiedJob' => null,
        ]);
    }

    /**
     * Verify two-field identity matching (Reference + Phone/Email) with anti-enumeration protection.
     */
    public function verify(VerifyServiceTrackingRequest $request): RedirectResponse
    {
        $reference = trim($request->input('reference'));
        $contact = strtolower(trim((string) $request->input('contact')));

        $job = ServiceJob::where('reference', $reference)->first();

        $contactMatches = false;
        if ($job) {
            $emailMatches = strtolower($job->customer_email) === $contact;
            $normalizedDbPhone = preg_replace('/[^\d]/', '', $job->customer_phone) ?? '';
            $normalizedInputPhone = preg_replace('/[^\d]/', '', $contact) ?? '';
            $phoneMatches = ($normalizedDbPhone !== '' && $normalizedInputPhone !== '')
                && (str_ends_with($normalizedDbPhone, $normalizedInputPhone) || str_ends_with($normalizedInputPhone, $normalizedDbPhone));

            $contactMatches = $emailMatches || $phoneMatches;
        }

        if (!$job || !$contactMatches) {
            throw ValidationException::withMessages([
                'contact' => 'No matching service record found for the provided details. Please verify your reference and contact number/email.',
            ]);
        }

        // Store verification token in session
        $request->session()->put("service_verified_{$job->reference}", true);
        $request->session()->put('service_guest_auth', $job->reference);

        return redirect()->route('services.show', ['reference' => $job->reference]);
    }

    /**
     * Display sanitized tracking details for an authenticated customer or verified guest session.
     */
    public function show(string $reference, Request $request): Response|RedirectResponse
    {
        $job = ServiceJob::where('reference', $reference)
            ->with(['statusHistories'])
            ->firstOrFail();

        $user = $request->user();
        $isVerifiedSession = $request->session()->get("service_verified_{$job->reference}", false) === true;
        $isCustomerOwner = $user && $job->customer_id === $user->id;
        $isStaff = $user && $user->isStaff();

        if (!$isVerifiedSession && !$isCustomerOwner && !$isStaff) {
            return redirect()->route('services.track', ['ref' => $reference])
                ->with('error', 'Please verify your contact details to access service tracking information.');
        }

        // Mask serial number for privacy
        $maskedSerial = null;
        if ($job->serial_number) {
            $len = strlen($job->serial_number);
            $visible = min(4, $len);
            $maskedSerial = str_repeat('•', max(0, $len - $visible)) . substr($job->serial_number, -$visible);
        }

        // Sanitize status history: strip internal notes and staff IDs
        $sanitizedHistories = $job->statusHistories->map(fn ($history) => [
            'id' => $history->id,
            'status' => $history->to_status,
            'customer_note' => $history->customer_note,
            'created_at' => $history->created_at?->toIso8601String(),
        ]);

        // Collection code security: revealed strictly to authenticated customer owner
        $activeCode = $job->activeCollectionCode;
        $plainCode = ($isCustomerOwner && $activeCode) ? $activeCode->decryptCode() : null;

        $maskedEmail = null;
        if ($job->customer_email && str_contains($job->customer_email, '@')) {
            $parts = explode('@', $job->customer_email, 2);
            $namePart = $parts[0];
            $domainPart = $parts[1];
            $visibleLen = min(2, strlen($namePart));
            $maskedEmail = substr($namePart, 0, $visibleLen) . '•••@' . $domainPart;
        }

        $latestWarranty = $job->latestWarranty;

        return Inertia::render('Services/Track', [
            'initialReference' => $job->reference,
            'verifiedJob' => [
                'reference' => $job->reference,
                'category' => $job->category,
                'device_brand' => $job->device_brand,
                'device_model' => $job->device_model,
                'serial_number' => $maskedSerial,
                'service_type' => $job->service_type,
                'reported_fault' => $job->reported_fault,
                'accessories_included' => $job->accessories_included,
                'status' => $job->status,
                'priority' => $job->priority,
                'created_at' => $job->created_at?->toIso8601String(),
                'status_histories' => $sanitizedHistories,
                'paid_amount_kobo' => $job->paid_amount_kobo,
                'payable_total_kobo' => $job->approvedEstimateTotalKobo(),
                'outstanding_balance_kobo' => $job->outstandingBalanceKobo(),
                'financial_settlement_status' => $job->financial_settlement_status,
                'evidence_review_status' => $job->evidence_review_status,
                'is_fully_paid' => $job->isFullyPaid(),
                'has_receipt' => $job->latestReceipt !== null,
                'pay_url' => route('services.pay', $job->reference),
                'receipt_url' => $job->latestReceipt ? route('services.receipt', $job->reference) : null,
                'is_customer_owner' => $isCustomerOwner,
                'collection_code' => $plainCode,
                'collection_code_formatted' => $plainCode ? \App\Models\ServiceCollectionCode::formatCode($plainCode) : null,
                'collection_code_expires_at' => $activeCode?->expires_at?->toIso8601String(),
                'customer_email_masked' => $maskedEmail,
                'has_warranty' => $latestWarranty !== null,
                'warranty_reference' => $latestWarranty?->warranty_reference,
                'warranty_is_active' => $latestWarranty?->isActive() ?? false,
                'warranty_expires_at' => $latestWarranty?->formattedExpiresAt(),
                'warranty_url' => $latestWarranty ? route('services.warranty', $job->reference) : null,
                'warranty_pdf_url' => $latestWarranty ? route('services.warranty.pdf', $job->reference) : null,
            ],
        ]);
    }
}

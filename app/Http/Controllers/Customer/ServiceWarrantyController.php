<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\ServiceJob;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class ServiceWarrantyController extends Controller
{
    /**
     * Display printable warranty certificate.
     */
    public function show(string $reference, Request $request): Response|RedirectResponse
    {
        $job = ServiceJob::where('reference', $reference)
            ->with(['latestHandover.warranty', 'currentEstimate', 'parts'])
            ->firstOrFail();

        $user = $request->user();
        $isVerifiedSession = $request->session()->get("service_verified_{$job->reference}", false) === true;
        $isCustomerOwner = $user && $job->customer_id === $user->id;
        $isStaff = $user && $user->isStaff();

        if (!$isVerifiedSession && !$isCustomerOwner && !$isStaff) {
            return redirect()->route('services.track', ['ref' => $reference])
                ->with('error', 'Please verify your contact details to access service warranty certificate.');
        }

        $handover = $job->latestHandover;
        $warranty = $handover?->warranty;

        if (!$warranty) {
            return redirect()->route('services.show', ['reference' => $reference])
                ->with('error', 'No active warranty certificate found for this service job.');
        }

        return Inertia::render('Services/Warranty', [
            'job' => [
                'reference' => $job->reference,
                'customer_name' => $job->customer_name,
                'device_brand' => $job->device_brand,
                'device_model' => $job->device_model,
                'serial_number' => $job->serial_number,
                'reported_fault' => $job->reported_fault,
            ],
            'warranty' => [
                'id' => $warranty->id,
                'reference' => $warranty->warranty_reference,
                'duration_days' => $warranty->duration_days,
                'starts_at_wat' => $warranty->formattedStartsAt(),
                'expires_at_wat' => $warranty->formattedExpiresAt(),
                'is_active' => $warranty->isActive(),
                'days_remaining' => $warranty->daysRemaining(),
                'status' => $warranty->status,
                'coverage_snapshot' => $warranty->coverage_snapshot,
                'certificate_data' => $warranty->certificate_data,
            ],
            'handover' => [
                'collector_name' => $handover->collector_name,
                'collector_type' => $handover->collector_type,
                'released_at_wat' => $handover->released_at?->setTimezone('Africa/Lagos')->format('d M Y, h:i A \W\A\T'),
            ],
        ]);
    }

    /**
     * Download official genuine PDF warranty certificate.
     */
    public function downloadPdf(string $reference, Request $request): HttpResponse|RedirectResponse
    {
        $job = ServiceJob::where('reference', $reference)
            ->with(['latestHandover.warranty'])
            ->firstOrFail();

        $user = $request->user();
        $isVerifiedSession = $request->session()->get("service_verified_{$job->reference}", false) === true;
        $isCustomerOwner = $user && $job->customer_id === $user->id;
        $isStaff = $user && $user->isStaff();

        if (!$isVerifiedSession && !$isCustomerOwner && !$isStaff) {
            abort(403, 'Unauthorized access to warranty certificate.');
        }

        $handover = $job->latestHandover;
        $warranty = $handover?->warranty;

        if (!$warranty) {
            return redirect()->route('services.show', ['reference' => $reference])
                ->with('error', 'No warranty certificate found.');
        }

        $html = $this->buildWarrantyPdfHtml($job, $warranty, $handover);

        $pdf = Pdf::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOptions([
                'defaultFont' => 'sans-serif',
                'isHtml5ParserEnabled' => true,
                'isRemoteEnabled' => false,
            ]);

        return $pdf->download("ASATECHUB-Warranty-{$warranty->warranty_reference}.pdf");
    }

    /**
     * Build self-contained HTML for warranty certificate PDF export.
     */
    protected function buildWarrantyPdfHtml(ServiceJob $job, \App\Models\ServiceWarranty $warranty, ?\App\Models\ServiceHandover $handover): string
    {
        $ref = htmlspecialchars($warranty->warranty_reference, ENT_QUOTES, 'UTF-8');
        $srvRef = htmlspecialchars($job->reference, ENT_QUOTES, 'UTF-8');
        $customerName = htmlspecialchars($job->customer_name, ENT_QUOTES, 'UTF-8');
        $device = htmlspecialchars("{$job->device_brand} {$job->device_model}", ENT_QUOTES, 'UTF-8');
        $serial = htmlspecialchars($job->serial_number ?? 'N/A', ENT_QUOTES, 'UTF-8');
        $fault = htmlspecialchars($job->reported_fault, ENT_QUOTES, 'UTF-8');
        $startsAt = htmlspecialchars($warranty->formattedStartsAt(), ENT_QUOTES, 'UTF-8');
        $expiresAt = htmlspecialchars($warranty->formattedExpiresAt(), ENT_QUOTES, 'UTF-8');
        $status = strtoupper($warranty->status);
        $collector = htmlspecialchars($handover?->collector_name ?? $job->customer_name, ENT_QUOTES, 'UTF-8');
        $collectorType = ucfirst(htmlspecialchars($handover?->collector_type ?? 'customer', ENT_QUOTES, 'UTF-8'));

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>ASATECHUB Warranty Certificate - {$ref}</title>
    <style>
        body { font-family: Helvetica, Arial, sans-serif; color: #0F172A; margin: 0; padding: 24px; font-size: 13px; line-height: 1.5; }
        .header { border-bottom: 2px solid #050B50; padding-bottom: 16px; margin-bottom: 24px; }
        .brand { font-size: 24px; font-weight: bold; color: #050B50; letter-spacing: 0.5px; }
        .tagline { font-size: 11px; color: #64748B; margin-top: 2px; }
        .title-badge { float: right; text-align: right; }
        .title { font-size: 18px; font-weight: bold; color: #0737A6; }
        .ref-pill { display: inline-block; background: #F8FAFC; border: 1px solid #E2E8F0; padding: 4px 10px; font-weight: bold; font-family: monospace; font-size: 14px; margin-top: 4px; }
        .status-badge { display: inline-block; padding: 3px 8px; font-size: 11px; font-weight: bold; border-radius: 4px; margin-top: 4px; background: #DCFCE7; color: #15803D; }
        .clear { clear: both; }
        .section { margin-bottom: 20px; }
        .section-title { font-size: 13px; font-weight: bold; color: #050B50; border-bottom: 1px solid #E2E8F0; padding-bottom: 4px; margin-bottom: 10px; text-transform: uppercase; letter-spacing: 0.5px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        th, td { padding: 8px 10px; text-align: left; vertical-align: top; }
        th { width: 30%; color: #64748B; font-weight: normal; font-size: 12px; background: #F8FAFC; border: 1px solid #E2E8F0; }
        td { width: 70%; border: 1px solid #E2E8F0; }
        .notice-box { background: #F8FAFC; border-left: 4px solid #00C8F8; padding: 12px; margin-top: 20px; font-size: 11px; color: #334155; }
        .footer { margin-top: 40px; padding-top: 12px; border-top: 1px solid #E2E8F0; text-align: center; font-size: 10px; color: #94A3B8; }
    </style>
</head>
<body>
    <div class="header">
        <div class="title-badge">
            <div class="title">REPAIR WARRANTY CERTIFICATE</div>
            <div class="ref-pill">{$ref}</div><br>
            <span class="status-badge">{$status}</span>
        </div>
        <div class="brand">ASATECHUB</div>
        <div class="tagline">Technology &bull; Reliability &bull; Customer Satisfaction &bull; Kaduna, Nigeria</div>
        <div class="clear"></div>
    </div>

    <div class="section">
        <div class="section-title">Hardware & Service Details</div>
        <table>
            <tr><th>Service Job Reference</th><td><strong>{$srvRef}</strong></td></tr>
            <tr><th>Customer Name</th><td>{$customerName}</td></tr>
            <tr><th>Device Brand & Model</th><td>{$device}</td></tr>
            <tr><th>Serial Number</th><td>{$serial}</td></tr>
            <tr><th>Reported Fault</th><td>{$fault}</td></tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Warranty Coverage Period (30 Calendar Days)</div>
        <table>
            <tr><th>Commencement Timestamp</th><td>{$startsAt}</td></tr>
            <tr><th>Expiration Timestamp</th><td><strong>{$expiresAt}</strong></td></tr>
            <tr><th>Custody Released To</th><td>{$collector} ({$collectorType})</td></tr>
        </table>
    </div>

    <div class="notice-box">
        <strong>Official Warranty Terms & Exclusions:</strong><br>
        This warranty covers workmanship, repair labor, and installed replacement parts against recurring defects under normal operating conditions for exactly 30 calendar days from device handover. This warranty strictly excludes physical drops, cracks, liquid ingress, customer tampering, broken warranty seals, electrical surges, or unauthorized third-party repairs.
    </div>

    <div class="footer">
        ASATECHUB Service Center &bull; Kaduna State, Nigeria &bull; Verified Electronic Warranty Certificate
    </div>
</body>
</html>
HTML;
    }
}

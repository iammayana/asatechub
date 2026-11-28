<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Exports\FulfilmentReportExporterService;
use App\Services\FulfilmentReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class FulfilmentReportController extends Controller
{
    public function __construct(
        protected FulfilmentReportService $reportService,
        protected FulfilmentReportExporterService $exporter
    ) {}

    /**
     * Display Fulfilment & Delivery Reports (Owner & Sales only).
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $timezone = config('app.timezone', 'Africa/Lagos');

        $startDate = $request->filled('start_date')
            ? Carbon::parse($request->input('start_date'), $timezone)->startOfDay()
            : now($timezone)->startOfMonth()->startOfDay();

        $endDate = $request->filled('end_date')
            ? Carbon::parse($request->input('end_date'), $timezone)->endOfDay()
            : now($timezone)->endOfDay();

        $params = [
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
        ];

        $report = $this->reportService->getReport($user, $params);

        return Inertia::render('Admin/Fulfilment/Reports', [
            'report' => $report,
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'timezone' => $timezone,
            ],
        ]);
    }

    /**
     * Export role-safe Fulfilment & Delivery Report as CSV.
     */
    public function exportCsv(Request $request): HttpResponse
    {
        $user = $request->user();
        $params = [
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
        ];

        $csv = $this->exporter->exportCsv($user, $params);
        $filename = 'asatechub_fulfilment_report_' . now()->format('Ymd_His') . '.csv';

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }

    /**
     * Export role-safe Fulfilment & Delivery Report as PDF.
     */
    public function exportPdf(Request $request): HttpResponse
    {
        $user = $request->user();
        $params = [
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
        ];

        $pdf = $this->exporter->exportPdf($user, $params);
        $filename = 'asatechub_fulfilment_report_' . now()->format('Ymd_His') . '.pdf';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
        ]);
    }
}

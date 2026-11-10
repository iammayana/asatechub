<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AdministrativeReportService;
use App\Services\Exports\ExcelReportExporterService;
use App\Services\Exports\PdfReportExporterService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class OperationalReportController extends Controller
{
    public function __construct(
        protected AdministrativeReportService $reportService,
        protected ExcelReportExporterService $excelExporter,
        protected PdfReportExporterService $pdfExporter
    ) {}

    /**
     * Display the operational reports dashboard.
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

        $salesReport = $this->reportService->getSalesReport($user, $params);
        $ordersReport = $this->reportService->getOrdersReport($user, $params);
        $paymentsReport = $this->reportService->getPaymentsReport($user, $params);
        $lowStockReport = $this->reportService->getLowStockReport($user);
        $costMarginReport = $user->isOwner() ? $this->reportService->getCostMarginReport($user, $params) : null;

        return Inertia::render('Admin/Reports/Index', [
            'salesReport' => $salesReport,
            'ordersReport' => $ordersReport,
            'paymentsReport' => $paymentsReport,
            'lowStockReport' => $lowStockReport,
            'costMarginReport' => $costMarginReport,
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'timezone' => $timezone,
            ],
            'isOwner' => $user->isOwner(),
        ]);
    }

    /**
     * Export operational report to branded Excel (.xlsx) workbook.
     */
    public function exportXlsx(Request $request, string $type = 'operational'): HttpResponse|RedirectResponse|JsonResponse
    {
        $user = $request->user();

        if ($type === 'cost_margin' && ! $user->isOwner()) {
            abort(403, 'Forbidden. Cost and margin reports are strictly restricted to the Business Owner.');
        }

        $params = [
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
        ];

        try {
            $content = $this->excelExporter->generateOperationalReport($user, $params);
            $filename = 'asatechub_operational_' . now()->format('Ymd_His') . '.xlsx';

            return response($content, 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
            ]);
        } catch (DomainException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Operational Excel export failed: ' . $e->getMessage(), ['exception' => $e]);

            if ($request->wantsJson()) {
                return response()->json(['message' => 'Unable to generate Operational Excel report. Please narrow your date range.'], 500);
            }

            return redirect()->back()->with('error', 'Unable to generate Operational Excel report. Please narrow your date range.');
        }
    }

    /**
     * Export operational report to branded, print-ready PDF (.pdf) document.
     */
    public function exportPdf(Request $request, string $type = 'operational'): HttpResponse|RedirectResponse|JsonResponse
    {
        $user = $request->user();

        if ($type === 'cost_margin' && ! $user->isOwner()) {
            abort(403, 'Forbidden. Cost and margin reports are strictly restricted to the Business Owner.');
        }

        $params = [
            'start_date' => $request->input('start_date'),
            'end_date' => $request->input('end_date'),
        ];

        try {
            $content = $this->pdfExporter->generateOperationalReport($user, $params);
            $filename = 'asatechub_operational_' . now()->format('Ymd_His') . '.pdf';

            return response($content, 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Cache-Control' => 'no-cache, no-store, must-revalidate',
            ]);
        } catch (DomainException $e) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return redirect()->back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Operational PDF export failed: ' . $e->getMessage(), ['exception' => $e]);

            if ($request->wantsJson()) {
                return response()->json(['message' => 'Unable to generate Operational PDF report. Please narrow your date range.'], 500);
            }

            return redirect()->back()->with('error', 'Unable to generate Operational PDF report. Please narrow your date range.');
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\Exports\ExcelReportExporterService;
use App\Services\Exports\PdfReportExporterService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogViewerController extends Controller
{
    public function __construct(
        protected AuditLogService $auditLogService,
        protected ExcelReportExporterService $excelExporter,
        protected PdfReportExporterService $pdfExporter
    ) {}

    /**
     * Display the paginated audit trail with role-safe payload sanitization.
     */
    public function index(Request $request): Response
    {
        $viewer = $request->user();

        $filters = [
            'staff_id' => $request->filled('staff_id') ? (int) $request->input('staff_id') : null,
            'action' => $request->filled('action') ? (string) $request->input('action') : null,
            'search' => $request->filled('search') ? (string) $request->input('search') : null,
            'date_from' => $request->filled('date_from') ? (string) $request->input('date_from') : null,
            'date_to' => $request->filled('date_to') ? (string) $request->input('date_to') : null,
        ];

        $perPage = min(max((int) $request->input('per_page', 25), 10), 100);
        $filters['per_page'] = $perPage;

        $paginatedLogs = $this->auditLogService->getPaginatedLogs($viewer, $filters);

        $staffMembers = User::staff()
            ->with('role:id,name,display_name')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role_id'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->role?->display_name ?? ucfirst($u->role?->name ?? 'Staff'),
            ]);

        $availableActions = AuditLog::query()
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->filter()
            ->values();

        return Inertia::render('Admin/Audit/Index', [
            'logs' => $paginatedLogs,
            'filters' => $filters,
            'staffMembers' => $staffMembers,
            'availableActions' => $availableActions,
            'isOwner' => $viewer->isOwner(),
        ]);
    }

    /**
     * Fetch a specific sanitized audit record for the detail modal viewer.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $viewer = $request->user();
        $log = $this->auditLogService->findAuthorizedLog($viewer, $id);

        if (! $log) {
            return response()->json([
                'message' => 'Audit log record not found or access unauthorized.',
            ], 404);
        }

        return response()->json([
            'log' => $log,
        ]);
    }

    /**
     * Export the filtered audit trail to branded Excel (.xlsx) workbook.
     */
    public function exportXlsx(Request $request): HttpResponse|RedirectResponse|JsonResponse
    {
        $viewer = $request->user();

        $filters = [
            'staff_id' => $request->filled('staff_id') ? (int) $request->input('staff_id') : null,
            'action' => $request->filled('action') ? (string) $request->input('action') : null,
            'search' => $request->filled('search') ? (string) $request->input('search') : null,
            'date_from' => $request->filled('date_from') ? (string) $request->input('date_from') : null,
            'date_to' => $request->filled('date_to') ? (string) $request->input('date_to') : null,
        ];

        try {
            $content = $this->excelExporter->generateAuditTrailReport($viewer, $filters);
            $filename = 'asatechub_audit_' . now()->format('Ymd_His') . '.xlsx';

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
            \Illuminate\Support\Facades\Log::error('Audit Excel export failed: ' . $e->getMessage(), ['exception' => $e]);

            if ($request->wantsJson()) {
                return response()->json(['message' => 'Unable to generate Audit Excel report. Please narrow your date range or filters.'], 500);
            }

            return redirect()->back()->with('error', 'Unable to generate Audit Excel report. Please narrow your date range or filters.');
        }
    }

    /**
     * Export the filtered audit trail to branded PDF (.pdf) document.
     */
    public function exportPdf(Request $request): HttpResponse|RedirectResponse|JsonResponse
    {
        $viewer = $request->user();

        $filters = [
            'staff_id' => $request->filled('staff_id') ? (int) $request->input('staff_id') : null,
            'action' => $request->filled('action') ? (string) $request->input('action') : null,
            'search' => $request->filled('search') ? (string) $request->input('search') : null,
            'date_from' => $request->filled('date_from') ? (string) $request->input('date_from') : null,
            'date_to' => $request->filled('date_to') ? (string) $request->input('date_to') : null,
        ];

        try {
            $content = $this->pdfExporter->generateAuditTrailReport($viewer, $filters);
            $filename = 'asatechub_audit_' . now()->format('Ymd_His') . '.pdf';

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
            \Illuminate\Support\Facades\Log::error('Audit PDF export failed: ' . $e->getMessage(), ['exception' => $e]);

            if ($request->wantsJson()) {
                return response()->json(['message' => 'Unable to generate Audit PDF report. Please narrow your date range or filters.'], 500);
            }

            return redirect()->back()->with('error', 'Unable to generate Audit PDF report. Please narrow your date range or filters.');
        }
    }
}

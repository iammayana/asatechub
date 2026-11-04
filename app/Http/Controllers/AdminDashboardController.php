<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockAlert;
use App\Models\StockCount;
use App\Models\StockIn;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AdminDashboardController extends Controller
{
    public function __construct(
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Display the administrative read-only dashboard.
     * Authorized for Owner and Sales staff. Technicians are restricted to /admin/technician/jobs.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        // Real counts directly from database; zero fabricated figures
        $metrics = [
            'total_products' => Product::count(),
            'published_products' => Product::where('is_published', true)->count(),
            'draft_products' => Product::where('is_draft', true)->count(),
            'archived_products' => Product::where('is_archived', true)->count(),
            'open_alerts' => StockAlert::open()->count(),
            'pending_stock_ins' => StockIn::where('status', StockIn::STATUS_PENDING)->count(),
            'pending_stock_counts' => StockCount::where('status', StockCount::STATUS_SUBMITTED)->count(),
        ];

        // Safe, role-scoped recent activity stream via AuditLogService
        // Confidential actions and Owner-only cost metrics are automatically redacted by AuditLogService
        $recentLogs = $this->auditLogService->getPaginatedLogs($user, ['per_page' => 8])->items();

        // Sanitize to clean array without Eloquent model overhead
        $recentActivity = array_map(function (array $log) {
            return [
                'id' => $log['id'],
                'created_at' => $log['created_at'],
                'actor_name' => $log['actor_name'] ?? 'System',
                'action' => $log['action'],
                'auditable_type' => $log['auditable_type'] ? class_basename($log['auditable_type']) : null,
                'auditable_id' => $log['auditable_id'],
            ];
        }, $recentLogs);

        return Inertia::render('Admin/Dashboard', [
            'metrics' => $metrics,
            'recent_activity' => $recentActivity,
        ]);
    }
}

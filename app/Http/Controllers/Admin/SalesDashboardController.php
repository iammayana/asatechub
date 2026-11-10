<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\StockCount;
use App\Models\StockIn;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SalesDashboardController extends Controller
{
    public function __construct(
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Display the dedicated Sales Staff Dashboard and Operational Workbench.
     * Authorized for Sales and Owner staff. Technicians and Customers are denied.
     */
    public function index(Request $request): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        // 1. Authoritative Server-Side Authorization Gate
        if (!$user || !$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            abort(403, 'Unauthorized: Access to Sales Dashboard is restricted to active Owner and Sales staff.');
        }

        // 2. Exact Real KPI Aggregation from Authoritative Database Sources
        $metrics = [
            'orders_awaiting_verification' => Order::where('payment_status', Order::PAYMENT_VERIFICATION_PENDING)->count(),
            'open_alerts' => StockAlert::open()->count(),
            'pending_restocks' => StockIn::where('status', StockIn::STATUS_PENDING)->count(),
            'draft_counts' => StockCount::where('status', StockCount::STATUS_DRAFT)->count(),
            'submitted_counts' => StockCount::where('status', StockCount::STATUS_SUBMITTED)->count(),
        ];

        // 3. Physical Stock Count Session Discovery (Strict Lifecycle Preservation)
        // Checks for any open draft stock count session accessible to staff
        $activeDraft = StockCount::with(['items', 'createdByStaff'])
            ->where('status', StockCount::STATUS_DRAFT)
            ->latest('id')
            ->first();

        $activeDraftData = null;
        if ($activeDraft) {
            $totalItems = $activeDraft->items->count();
            $countedItems = $activeDraft->items->whereNotNull('counted_quantity')->count();
            $discrepanciesCount = $activeDraft->items->where('difference', '!=', 0)->count();

            $activeDraftData = [
                'id' => $activeDraft->id,
                'count_reference' => $activeDraft->count_reference,
                'status' => $activeDraft->status,
                'total_items' => $totalItems,
                'counted_items' => $countedItems,
                'discrepancies_count' => $discrepanciesCount,
                'created_by' => $activeDraft->createdByStaff?->name ?? 'Staff',
                'created_at' => $activeDraft->created_at?->toISOString(),
                // Uses authoritative route-model binding parameter {stockCount:count_reference}
                'url' => route('admin.inventory.counts.show', ['stockCount' => $activeDraft->count_reference]),
            ];
        }

        // 4. Live Catalog Availability & Selling Price Lookup
        // Canonical price: base_price_kobo. Owner cost_price_kobo is strictly omitted.
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);

        $productsQuery = Product::with(['inventory', 'category'])
            ->where('is_archived', false)
            ->select([
                'id',
                'category_id',
                'name',
                'slug',
                'sku',
                'base_price_kobo',
                'compare_at_price_kobo',
                'is_published',
            ]);

        if ($search !== '') {
            $productsQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%");
            });
        }

        $catalogProducts = $productsQuery->orderBy('name')
            ->limit(20)
            ->get()
            ->map(function (Product $prod) {
                $inv = $prod->inventory;
                $onHand = $inv?->on_hand ?? 0;
                $reserved = $inv?->reserved ?? 0;
                $available = $onHand - $reserved;
                $threshold = $inv?->low_stock_threshold ?? 0;

                $statusBadge = 'in_stock';
                if ($available <= 0) {
                    $statusBadge = 'out_of_stock';
                } elseif ($available <= $threshold) {
                    $statusBadge = 'low_stock';
                }

                return [
                    'id' => $prod->id,
                    'name' => $prod->name,
                    'slug' => $prod->slug,
                    'sku' => $prod->sku ?? '-',
                    'category_name' => $prod->category?->name ?? 'Uncategorized',
                    'base_price_kobo' => $prod->base_price_kobo,
                    'base_price_formatted' => '₦' . number_format($prod->base_price_kobo / 100, 2),
                    'on_hand' => $onHand,
                    'reserved' => $reserved,
                    'available' => $available,
                    'low_stock_threshold' => $threshold,
                    'status_badge' => $statusBadge,
                    'is_published' => $prod->is_published,
                    'edit_url' => route('admin.products.edit', $prod->slug),
                ];
            });

        // 5. Scoped Operational Activity Stream via Authoritative AuditLogService
        // Automatically redacts confidential actions, costs, margins, and masks IPs
        $recentPaginator = $this->auditLogService->getPaginatedLogs($user, ['per_page' => 6]);
        $recentLogs = $recentPaginator->items();

        $recentActivity = array_map(function ($log) {
            $isArr = is_array($log);

            return [
                'id' => $isArr ? ($log['id'] ?? null) : $log->id,
                'created_at' => $isArr ? ($log['created_at'] ?? null) : $log->created_at?->toISOString(),
                'actor_name' => $isArr ? ($log['actor_name'] ?? 'System') : ($log->user?->name ?? 'System'),
                'action' => $isArr ? ($log['action'] ?? '') : $log->action,
                'auditable_type' => $isArr
                    ? (!empty($log['auditable_type']) ? class_basename($log['auditable_type']) : null)
                    : ($log->auditable_type ? class_basename($log->auditable_type) : null),
                'auditable_id' => $isArr ? ($log['auditable_id'] ?? null) : $log->auditable_id,
            ];
        }, $recentLogs);

        // 6. Verified Phase 2 Operational Routes Dictionary
        $routes = [
            'products' => route('admin.products'),
            'inventory_alerts' => route('admin.inventory.alerts.index'),
            'restock_queue' => route('admin.inventory.restock-queue'),
            'counts_index' => route('admin.inventory.counts.index'),
            'counts_create' => route('admin.inventory.counts.store'),
            'reports' => route('admin.reports.index'),
            'audit' => route('admin.audit.index'),
            'orders_track' => route('orders.track'),
        ];

        return Inertia::render('Admin/Sales/Dashboard', [
            'metrics' => $metrics,
            'active_draft_session' => $activeDraftData,
            'catalog_products' => $catalogProducts,
            'recent_activity' => $recentActivity,
            'filters' => [
                'search' => $search,
            ],
            'routes' => $routes,
        ]);
    }
}

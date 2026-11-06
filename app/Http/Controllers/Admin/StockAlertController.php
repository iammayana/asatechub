<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\StockAlert;
use App\Models\User;
use App\Services\StockAlertService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StockAlertController extends Controller
{
    public function __construct(
        protected StockAlertService $alertService
    ) {}

    /**
     * Display low-stock alerts.
     * Authorized for Owner and Sales staff.
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        if (!$user || !$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            abort(403, 'Unauthorized: Access to stock alerts is restricted to active Owner and Sales staff.');
        }

        $status = (string) $request->query('status', 'open');
        $search = mb_substr(trim((string) $request->query('search', '')), 0, 100);

        $query = StockAlert::with([
            'alertable.category',
            'alertable.inventory',
            'acknowledgedByStaff',
            'resolvedByMovement',
        ])->orderBy('created_at', 'desc');

        if ($status === 'open') {
            $query->open();
        } elseif (in_array($status, [StockAlert::STATUS_NEW, StockAlert::STATUS_ACKNOWLEDGED, StockAlert::STATUS_RESOLVED], true)) {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $escapedSearch = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->whereHasMorph('alertable', [Product::class], function ($q) use ($escapedSearch) {
                $q->where('name', 'like', "%{$escapedSearch}%")
                    ->orWhere('sku', 'like', "%{$escapedSearch}%");
            });
        }

        $paginator = $query->paginate(15)->withQueryString();

        $transformed = $paginator->getCollection()->map(function (StockAlert $alert) {
            /** @var Product|null $product */
            $product = $alert->alertable instanceof Product ? $alert->alertable : null;
            $inv = $product?->inventory;

            $onHand = $inv?->on_hand ?? 0;
            $reserved = $inv?->reserved ?? 0;
            $available = $onHand - $reserved;

            return [
                'id' => $alert->id,
                'kind' => $alert->kind,
                'threshold' => $alert->threshold,
                'metric_at_breach' => $alert->metric_at_breach,
                'status' => $alert->status,
                'created_at' => $alert->created_at?->toISOString(),
                'acknowledged_at' => $alert->acknowledged_at?->toISOString(),
                'acknowledged_by' => $alert->acknowledgedByStaff?->name,
                'resolved_at' => $alert->resolved_at?->toISOString(),
                'product_id' => $product?->id,
                'product_name' => $product?->name ?? 'Unknown Item',
                'product_sku' => $product?->sku ?? '—',
                'category_name' => $product?->category?->name ?? 'Uncategorized',
                'current_on_hand' => $onHand,
                'current_reserved' => $reserved,
                'current_available' => $available,
            ];
        });

        $paginator->setCollection($transformed);

        $summary = [
            'total_open' => StockAlert::open()->count(),
            'new' => StockAlert::where('status', StockAlert::STATUS_NEW)->count(),
            'acknowledged' => StockAlert::where('status', StockAlert::STATUS_ACKNOWLEDGED)->count(),
            'resolved' => StockAlert::where('status', StockAlert::STATUS_RESOLVED)->count(),
        ];

        return Inertia::render('Admin/Inventory/Alerts', [
            'alerts' => $paginator,
            'summary' => $summary,
            'filters' => [
                'status' => $status,
                'search' => $search,
            ],
            'canAcknowledge' => $user->isSales() || $user->isOwner(),
        ]);
    }

    /**
     * Acknowledge an open low stock alert (Sales or Owner).
     */
    public function acknowledge(Request $request, StockAlert $stockAlert): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (!$user || !$user->is_active || (!$user->isOwner() && !$user->isSales())) {
            abort(403, 'Unauthorized: Only active Sales or Owner staff can acknowledge stock alerts.');
        }

        $this->alertService->acknowledgeAlert($user, $stockAlert);

        return back()->with('success', 'Low-stock alert acknowledged.');
    }
}

<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentVerification;
use App\Models\Product;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdministrativeReportService
{
    /**
     * Generate sales report by category based strictly on paid orders.
     *
     * @param  array{start_date?: string|null, end_date?: string|null}  $params
     */
    public function getSalesReport(User $user, array $params = []): array
    {
        if (! $user->is_active || (! $user->isOwner() && ! $user->isSales())) {
            throw new AuthorizationException('Forbidden. Access to sales reports requires an active Owner or Sales staff identity.');
        }

        $timezone = config('app.timezone', 'Africa/Lagos');
        $startDate = ! empty($params['start_date'])
            ? Carbon::parse($params['start_date'], $timezone)->startOfDay()
            : now($timezone)->startOfMonth()->startOfDay();
        $endDate = ! empty($params['end_date'])
            ? Carbon::parse($params['end_date'], $timezone)->endOfDay()
            : now($timezone)->endOfDay();

        // Query paid and post-paid orders in date range
        $ordersQuery = Order::query()
            ->whereBetween('created_at', [$startDate, $endDate]);

        $allOrders = (clone $ordersQuery)->get();

        $paidOrders = $allOrders->filter(function (Order $order) {
            return in_array($order->payment_status, ['paid', 'refunded', 'partially_refunded'], true);
        });

        $hasData = $paidOrders->isNotEmpty();

        $grossPaidSalesKobo = (int) $paidOrders->sum('total_amount_kobo');
        $refundedOrdersCount = $paidOrders->filter(fn (Order $o) => in_array($o->payment_status, ['refunded', 'partially_refunded'], true))->count();

        // Refund accounting rule (Directive §8):
        // If there are refunded/partially_refunded orders and refund deductions cannot be verified,
        // mark refund status UNRECONCILED and net sales null/unreconciled rather than inventing 0 deductions.
        if ($refundedOrdersCount > 0) {
            $refundStatus = 'unreconciled';
            $refundDeductionsKobo = null;
            $netSalesKobo = null;
        } else {
            $refundStatus = 'reconciled';
            $refundDeductionsKobo = 0;
            $netSalesKobo = $grossPaidSalesKobo;
        }

        // Operational non-revenue order counts
        $unpaidCount = $allOrders->where('payment_status', 'awaiting_payment')->count();
        $verificationPendingCount = $allOrders->where('payment_status', 'verification_pending')->count();
        $expiredCount = $allOrders->where('payment_status', 'expired')->count();
        $cancelledCount = $allOrders->where('fulfilment_status', 'cancelled')->count();

        // Break down sales by product category for paid orders
        $categoryBreakdown = [];
        if ($hasData) {
            $paidOrderIds = $paidOrders->pluck('id')->all();

            // Preserve historical attribution and prevent revenue loss for unassigned/unlinked categories
            $categorySales = DB::table('order_items')
                ->leftJoin('products', 'order_items.product_id', '=', 'products.id')
                ->leftJoin('categories', 'products.category_id', '=', 'categories.id')
                ->whereIn('order_items.order_id', $paidOrderIds)
                ->select(
                    DB::raw("COALESCE(categories.id, 0) as category_id"),
                    DB::raw("COALESCE(categories.name, 'Uncategorized') as category_name"),
                    DB::raw("COALESCE(categories.slug, 'uncategorized') as category_slug"),
                    DB::raw('SUM(order_items.quantity) as items_sold'),
                    DB::raw('SUM(order_items.line_total_kobo) as total_revenue_kobo')
                )
                ->groupBy(DB::raw("COALESCE(categories.id, 0)"), DB::raw("COALESCE(categories.name, 'Uncategorized')"), DB::raw("COALESCE(categories.slug, 'uncategorized')"))
                ->get();

            foreach ($categorySales as $row) {
                $categoryBreakdown[] = [
                    'category_id' => $row->category_id,
                    'category_name' => $row->category_name,
                    'category_slug' => $row->category_slug,
                    'items_sold' => (int) $row->items_sold,
                    'total_revenue_kobo' => (int) $row->total_revenue_kobo,
                ];
            }
        }

        return [
            'has_data' => $hasData,
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'timezone' => $timezone,
            ],
            'summary' => [
                'paid_orders_count' => $paidOrders->count(),
                'gross_paid_sales_kobo' => $grossPaidSalesKobo,
                'refund_status' => $refundStatus,
                'refund_deductions_kobo' => $refundDeductionsKobo,
                'net_sales_kobo' => $netSalesKobo,
                'unreconciled_refund_orders_count' => $refundedOrdersCount,
            ],
            'operational_volume' => [
                'awaiting_payment_count' => $unpaidCount,
                'verification_pending_count' => $verificationPendingCount,
                'expired_count' => $expiredCount,
                'cancelled_count' => $cancelledCount,
            ],
            'categories' => $categoryBreakdown,
            'message' => $hasData ? null : 'No data for this period',
        ];
    }

    /**
     * Generate orders report broken down by payment, fulfilment, and delay states.
     *
     * @param  array{start_date?: string|null, end_date?: string|null}  $params
     */
    public function getOrdersReport(User $user, array $params = []): array
    {
        if (! $user->is_active || (! $user->isOwner() && ! $user->isSales())) {
            throw new AuthorizationException('Forbidden. Access to orders reports requires an active Owner or Sales staff identity.');
        }

        $timezone = config('app.timezone', 'Africa/Lagos');
        $startDate = ! empty($params['start_date'])
            ? Carbon::parse($params['start_date'], $timezone)->startOfDay()
            : now($timezone)->startOfMonth()->startOfDay();
        $endDate = ! empty($params['end_date'])
            ? Carbon::parse($params['end_date'], $timezone)->endOfDay()
            : now($timezone)->endOfDay();

        $orders = Order::whereBetween('created_at', [$startDate, $endDate])->get();
        $hasData = $orders->isNotEmpty();

        $paymentStatusCounts = [
            'awaiting_payment' => $orders->where('payment_status', 'awaiting_payment')->count(),
            'verification_pending' => $orders->where('payment_status', 'verification_pending')->count(),
            'paid' => $orders->where('payment_status', 'paid')->count(),
            'expired' => $orders->where('payment_status', 'expired')->count(),
            'refunded' => $orders->where('payment_status', 'refunded')->count(),
            'partially_refunded' => $orders->where('payment_status', 'partially_refunded')->count(),
        ];

        $fulfilmentStatusCounts = [];
        $fulfilmentStages = [
            'awaiting_payment', 'processing', 'picking', 'packed',
            'ready', 'ready_for_collection', 'shipped', 'delivered', 'collected', 'cancelled',
        ];
        foreach ($fulfilmentStages as $stage) {
            $fulfilmentStatusCounts[$stage] = $orders->where('fulfilment_status', $stage)->count();
        }

        $deliveryCount = $orders->where('fulfilment_type', 'delivery')->count();
        $collectionCount = $orders->where('fulfilment_type', 'collection')->count();
        $delayedCount = $orders->where('is_delayed', true)->count();

        return [
            'has_data' => $hasData,
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'timezone' => $timezone,
            ],
            'total_orders' => $orders->count(),
            'payment_status_breakdown' => $paymentStatusCounts,
            'fulfilment_status_breakdown' => $fulfilmentStatusCounts,
            'fulfilment_type_breakdown' => [
                'delivery' => $deliveryCount,
                'collection' => $collectionCount,
            ],
            'delayed_orders_count' => $delayedCount,
            'message' => $hasData ? null : 'No data for this period',
        ];
    }

    /**
     * Generate payments report for verified manual bank transfers.
     * Order and future service repair payments are strictly separated.
     *
     * @param  array{start_date?: string|null, end_date?: string|null}  $params
     */
    public function getPaymentsReport(User $user, array $params = []): array
    {
        if (! $user->is_active || (! $user->isOwner() && ! $user->isSales())) {
            throw new AuthorizationException('Forbidden. Access to payment reports requires an active Owner or Sales staff identity.');
        }

        $timezone = config('app.timezone', 'Africa/Lagos');
        $startDate = ! empty($params['start_date'])
            ? Carbon::parse($params['start_date'], $timezone)->startOfDay()
            : now($timezone)->startOfMonth()->startOfDay();
        $endDate = ! empty($params['end_date'])
            ? Carbon::parse($params['end_date'], $timezone)->endOfDay()
            : now($timezone)->endOfDay();

        $verifications = PaymentVerification::with('staff:id,name')
            ->whereBetween('verified_at', [$startDate, $endDate])
            ->get();

        $hasData = $verifications->isNotEmpty();

        $approvedVerifications = $verifications->where('action', 'approved');
        $rejectedVerifications = $verifications->where('action', 'rejected');

        $totalVerifiedAmountKobo = (int) $approvedVerifications->sum('verified_amount_kobo');

        $rejectionsByReason = [
            'amount_mismatch' => $rejectedVerifications->where('rejection_reason', 'amount_mismatch')->count(),
            'transfer_not_found' => $rejectedVerifications->where('rejection_reason', 'transfer_not_found')->count(),
            'receipt_unclear' => $rejectedVerifications->where('rejection_reason', 'receipt_unclear')->count(),
            'wrong_reference' => $rejectedVerifications->where('rejection_reason', 'wrong_reference')->count(),
        ];

        // Staff performance breakdown (Owner only; Sales gets total counts only)
        $staffBreakdown = [];
        if ($user->isOwner() && $hasData) {
            $byStaff = $verifications->groupBy('staff_id');
            foreach ($byStaff as $staffId => $items) {
                $staffName = $items->first()->staff?->name ?? "Staff #{$staffId}";
                $staffBreakdown[] = [
                    'staff_id' => $staffId,
                    'staff_name' => $staffName,
                    'approved_count' => $items->where('action', 'approved')->count(),
                    'approved_amount_kobo' => (int) $items->where('action', 'approved')->sum('verified_amount_kobo'),
                    'rejected_count' => $items->where('action', 'rejected')->count(),
                ];
            }
        }

        return [
            'has_data' => $hasData,
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'timezone' => $timezone,
            ],
            'order_payments' => [
                'verified_transfers_count' => $approvedVerifications->count(),
                'verified_transfers_total_kobo' => $totalVerifiedAmountKobo,
                'rejected_transfers_count' => $rejectedVerifications->count(),
                'rejections_by_reason' => $rejectionsByReason,
                'staff_breakdown' => $staffBreakdown,
            ],
            // Hard invariant: Phase 3 service payments tracked on separate ledger; currently 0 (unfabricated)
            'service_payments' => [
                'status' => 'deferred_phase_3',
                'verified_count' => 0,
                'verified_amount_kobo' => 0,
            ],
            'message' => $hasData ? null : 'No data for this period',
        ];
    }

    /**
     * Generate low-stock report based strictly on Available = on_hand - reserved.
     * Cost prices are strictly redacted unless viewed by Owner.
     */
    public function getLowStockReport(User $user): array
    {
        if (! $user->is_active || (! $user->isOwner() && ! $user->isSales())) {
            throw new AuthorizationException('Forbidden. Access to low stock reports requires an active Owner or Sales staff identity.');
        }

        $isOwner = $user->isOwner();

        $inventories = Inventory::with(['product:id,name,sku,category_id,base_price_kobo,cost_price_kobo,is_published'])
            ->get();

        $lowStockItems = [];

        foreach ($inventories as $inv) {
            $available = $inv->on_hand - $inv->reserved;
            if ($available <= $inv->low_stock_threshold) {
                $product = $inv->product;
                if (! $product) {
                    continue;
                }

                $badge = 'low_stock';
                if ($available <= 0) {
                    $badge = 'out_of_stock';
                } elseif ($available <= (int) floor($inv->low_stock_threshold / 2)) {
                    $badge = 'critical';
                }

                $itemData = [
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'sku' => $product->sku,
                    'on_hand' => $inv->on_hand,
                    'reserved' => $inv->reserved,
                    'available' => $available,
                    'threshold' => $inv->low_stock_threshold,
                    'status_badge' => $badge,
                    'selling_price_kobo' => $product->base_price_kobo,
                ];

                // Cost price strictly restricted to Owner
                if ($isOwner) {
                    $itemData['cost_price_kobo'] = $product->cost_price_kobo;
                }

                $lowStockItems[] = $itemData;
            }
        }

        $hasData = count($lowStockItems) > 0;

        return [
            'has_data' => $hasData,
            'total_low_stock_count' => count($lowStockItems),
            'items' => $lowStockItems,
            'message' => $hasData ? null : 'No low stock products detected.',
        ];
    }

    /**
     * Generate Owner-only cost and margin report.
     * STRICTLY FORBIDDEN TO SALES, TECHNICIAN, AND CUSTOMER ROLES.
     *
     * @param  array{start_date?: string|null, end_date?: string|null}  $params
     */
    public function getCostMarginReport(User $user, array $params = []): array
    {
        if (! $user->is_active || ! $user->isOwner()) {
            throw new AuthorizationException('Forbidden. Cost and margin reports are strictly restricted to the Business Owner.');
        }

        $timezone = config('app.timezone', 'Africa/Lagos');
        $startDate = ! empty($params['start_date'])
            ? Carbon::parse($params['start_date'], $timezone)->startOfDay()
            : now($timezone)->startOfMonth()->startOfDay();
        $endDate = ! empty($params['end_date'])
            ? Carbon::parse($params['end_date'], $timezone)->endOfDay()
            : now($timezone)->endOfDay();

        $paidOrders = Order::whereBetween('created_at', [$startDate, $endDate])
            ->whereIn('payment_status', ['paid', 'refunded', 'partially_refunded'])
            ->get();

        $hasData = $paidOrders->isNotEmpty();

        $totalRevenueKobo = (int) $paidOrders->sum('total_amount_kobo');
        $totalRecordedCostKobo = 0;
        $totalRevenueWithCostKobo = 0;
        $unrecordedCostCount = 0;
        $productBreakdown = [];

        if ($hasData) {
            $paidOrderIds = $paidOrders->pluck('id')->all();

            $orderItems = DB::table('order_items')
                ->leftJoin('products', 'order_items.product_id', '=', 'products.id')
                ->whereIn('order_items.order_id', $paidOrderIds)
                ->select(
                    'order_items.product_id',
                    'order_items.product_name',
                    'products.name as current_product_name',
                    'products.sku as product_sku',
                    'products.cost_price_kobo',
                    'order_items.unit_price_kobo',
                    'order_items.quantity',
                    'order_items.line_total_kobo'
                )
                ->get();

            $grouped = $orderItems->groupBy('product_id');

            foreach ($grouped as $productId => $items) {
                $first = $items->first();
                $unitsSold = (int) $items->sum('quantity');
                $revenueKobo = (int) $items->sum('line_total_kobo');
                $productName = $first->current_product_name ?: $first->product_name;

                $hasCostBasis = $first->cost_price_kobo !== null;

                if ($hasCostBasis) {
                    $costPerUnit = (int) $first->cost_price_kobo;
                    $totalProductCostKobo = $costPerUnit * $unitsSold;
                    $grossProfitKobo = $revenueKobo - $totalProductCostKobo;
                    $marginPercent = $revenueKobo > 0 ? round(($grossProfitKobo / $revenueKobo) * 100, 2) : 0.0;

                    $totalRecordedCostKobo += $totalProductCostKobo;
                    $totalRevenueWithCostKobo += $revenueKobo;

                    $productBreakdown[] = [
                        'product_id' => $productId,
                        'name' => $productName,
                        'sku' => $first->product_sku ?? '—',
                        'cost_basis_status' => 'recorded',
                        'units_sold' => $unitsSold,
                        'revenue_kobo' => $revenueKobo,
                        'unit_cost_kobo' => $costPerUnit,
                        'total_cost_kobo' => $totalProductCostKobo,
                        'gross_profit_kobo' => $grossProfitKobo,
                        'margin_percent' => $marginPercent,
                    ];
                } else {
                    $unrecordedCostCount++;

                    // Truthful financial reporting: never fabricate 0 cost or 100% margin when cost basis is not recorded
                    $productBreakdown[] = [
                        'product_id' => $productId,
                        'name' => $productName,
                        'sku' => $first->product_sku ?? '—',
                        'cost_basis_status' => 'unrecorded',
                        'units_sold' => $unitsSold,
                        'revenue_kobo' => $revenueKobo,
                        'unit_cost_kobo' => null,
                        'total_cost_kobo' => null,
                        'gross_profit_kobo' => null,
                        'margin_percent' => null,
                    ];
                }
            }
        }

        if (! $hasData) {
            $costBasisStatus = 'not_applicable';
            $notes = 'Cost basis not applicable — no paid sales recorded in reporting period.';
        } elseif ($unrecordedCostCount > 0) {
            $costBasisStatus = 'incomplete';
            $notes = "Incomplete cost basis: {$unrecordedCostCount} sold product(s) lack a verified cost price. Unrecorded products are excluded from margin calculations rather than fabricating a zero cost.";
        } else {
            $costBasisStatus = 'complete';
            $notes = 'Complete verified cost basis across all sold products.';
        }

        $grossProfitRecordedKobo = $totalRevenueWithCostKobo - $totalRecordedCostKobo;
        $overallMarginPercent = $totalRevenueWithCostKobo > 0
            ? round(($grossProfitRecordedKobo / $totalRevenueWithCostKobo) * 100, 2)
            : ($costBasisStatus === 'complete' ? 0.0 : null);

        return [
            'has_data' => $hasData,
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'timezone' => $timezone,
            ],
            'summary' => [
                'cost_basis_status' => $costBasisStatus,
                'unrecorded_cost_products_count' => $unrecordedCostCount,
                'total_revenue_kobo' => $totalRevenueKobo,
                'total_cost_kobo' => $totalRecordedCostKobo,
                'gross_profit_kobo' => $costBasisStatus === 'complete' ? ($totalRevenueKobo - $totalRecordedCostKobo) : $grossProfitRecordedKobo,
                'overall_margin_percent' => $overallMarginPercent,
                'notes' => $notes,
            ],
            'products' => $productBreakdown,
            'message' => $hasData ? null : 'No data for this period',
        ];
    }
}

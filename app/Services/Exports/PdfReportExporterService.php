<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Models\Order;
use App\Models\PaymentVerification;
use App\Models\User;
use App\Services\AdministrativeReportService;
use App\Services\AuditLogService;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;

class PdfReportExporterService
{
    public const MAX_EXPORT_RECORDS = 5000;

    public function __construct(
        protected AdministrativeReportService $reportService,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Generate branded Operational Performance PDF Report.
     * Enforces strict role-safety and confidential data redaction for non-Owners.
     *
     * @param  array{start_date?: string|null, end_date?: string|null}  $params
     */
    public function generateOperationalReport(User $user, array $params = []): string
    {
        return $this->executeWithSafeMemoryLimit(function () use ($user, $params) {
            if (! $user->is_active || (! $user->isOwner() && ! $user->isSales())) {
                throw new AuthorizationException('Forbidden. Access to operational reports requires an active Owner or Sales staff identity.');
            }

            $isOwner = $user->isOwner();
            $timezone = config('app.timezone', 'Africa/Lagos');
            $startDate = ! empty($params['start_date'])
                ? Carbon::parse($params['start_date'], $timezone)->startOfDay()
                : now($timezone)->startOfMonth()->startOfDay();
            $endDate = ! empty($params['end_date'])
                ? Carbon::parse($params['end_date'], $timezone)->endOfDay()
                : now($timezone)->endOfDay();

            // 1. Fetch reports
            $salesReport = $this->reportService->getSalesReport($user, $params);
            $ordersReport = $this->reportService->getOrdersReport($user, $params);
            $paymentsReport = $this->reportService->getPaymentsReport($user, $params);
            $lowStockReport = $this->reportService->getLowStockReport($user);
            $costMarginReport = $isOwner ? $this->reportService->getCostMarginReport($user, $params) : null;

            // Capacity check
            $orderCount = Order::whereBetween('created_at', [$startDate, $endDate])->count();
            $paymentCount = PaymentVerification::whereBetween('verified_at', [$startDate, $endDate])->count();
            if ($orderCount > self::MAX_EXPORT_RECORDS || $paymentCount > self::MAX_EXPORT_RECORDS) {
                $larger = max($orderCount, $paymentCount);
                throw new DomainException("PDF export exceeds the " . number_format(self::MAX_EXPORT_RECORDS) . " record safety limit ({$larger} records). Please narrow your date range.");
            }

            $html = $this->renderOperationalReportHtml(
                $user,
                $salesReport,
                $ordersReport,
                $paymentsReport,
                $lowStockReport,
                $costMarginReport,
                $startDate,
                $endDate,
                $isOwner
            );

            $pdf = Pdf::loadHTML($html);
            $pdf->setPaper('a4', 'portrait');

            return $pdf->output();
        });
    }

    /**
     * Generate branded Audit Trail PDF Report.
     *
     * @param  array{staff_id?: int|null, action?: string|null, search?: string|null, date_from?: string|null, date_to?: string|null}  $filters
     */
    public function generateAuditTrailReport(User $viewer, array $filters = []): string
    {
        return $this->executeWithSafeMemoryLimit(function () use ($viewer, $filters) {
            if (! $viewer->is_active || (! $viewer->isOwner() && ! $viewer->isSales())) {
                throw new AuthorizationException('Forbidden. Access to audit trail exports requires an active Owner or Sales staff identity.');
            }

            $isOwner = $viewer->isOwner();
            $query = $this->auditLogService->buildAuthorizedQuery($viewer);

            if (! empty($filters['staff_id'])) {
                $query->where('user_id', $filters['staff_id']);
            }
            if (! empty($filters['action'])) {
                $query->where('action', $filters['action']);
            }
            if (! empty($filters['search'])) {
                $search = '%' . $filters['search'] . '%';
                $query->where(function ($q) use ($search) {
                    $q->where('action', 'like', $search)
                        ->orWhere('auditable_type', 'like', $search)
                        ->orWhere('ip_address', 'like', $search);
                });
            }
            if (! empty($filters['date_from'])) {
                $query->where('created_at', '>=', Carbon::parse($filters['date_from'])->startOfDay());
            }
            if (! empty($filters['date_to'])) {
                $query->where('created_at', '<=', Carbon::parse($filters['date_to'])->endOfDay());
            }

            $count = $query->count();
            if ($count > self::MAX_EXPORT_RECORDS) {
                throw new DomainException("PDF export exceeds the " . number_format(self::MAX_EXPORT_RECORDS) . " record safety limit ({$count} records). Please narrow your filters.");
            }

            $logs = $query->with('user:id,name,email')->orderByDesc('id')->get();

            $html = $this->renderAuditTrailHtml($viewer, $logs, $filters, $count, $isOwner);

            $pdf = Pdf::loadHTML($html);
            $pdf->setPaper('a4', 'portrait');

            return $pdf->output();
        });
    }

    /**
     * Execute callback with a temporary minimum memory allowance (256MB).
     *
     * Note: This temporarily raises PHP's memory limit to 256MB if the current environment
     * setting is lower, and guarantees restoration of the original environment limit in a
     * finally block. It does not enforce a hard ceiling if the environment limit is already
     * higher (e.g., in CLI or high-capacity PHP-FPM pools). System memory protection is
     * enforced at the application layer via self::MAX_EXPORT_RECORDS (5,000 records).
     */
    protected function executeWithSafeMemoryLimit(callable $callback): string
    {
        $currentLimit = ini_get('memory_limit') ?: '128M';
        $targetLimit = '256M';
        $needsAdjustment = false;

        if ($currentLimit !== '-1') {
            $currentBytes = $this->parseMemoryBytes($currentLimit);
            $targetBytes = 256 * 1024 * 1024;
            if ($currentBytes < $targetBytes) {
                $needsAdjustment = true;
                @ini_set('memory_limit', $targetLimit);
            }
        }

        try {
            return $callback();
        } finally {
            if ($needsAdjustment) {
                @ini_set('memory_limit', $currentLimit);
            }
        }
    }

    /**
     * Parse human-readable memory string (e.g., '128M', '1G') to integer bytes.
     */
    protected function parseMemoryBytes(string $val): int
    {
        $val = trim($val);
        $last = strtolower($val[strlen($val) - 1]);
        $num = (int) substr($val, 0, -1);

        return match ($last) {
            'g' => $num * 1024 * 1024 * 1024,
            'm' => $num * 1024 * 1024,
            'k' => $num * 1024,
            default => (int) $val,
        };
    }

    /**
     * Render the HTML template for Operational Report PDF.
     */
    protected function renderOperationalReportHtml(
        User $user,
        array $sales,
        array $orders,
        array $payments,
        array $inventory,
        ?array $costMargin,
        Carbon $startDate,
        Carbon $endDate,
        bool $isOwner
    ): string {
        $watTimestamp = ExportBrandingService::formatWat();
        $periodLabel = $startDate->format('01 M') . ' – ' . $endDate->format('d M Y');

        $grossSalesFmt = '₦' . number_format($sales['summary']['gross_paid_sales_kobo'] / 100, 2);
        $paidOrdersFmt = number_format($sales['summary']['paid_orders_count']);
        $lowStockFmt = number_format($inventory['total_low_stock_count']);

        ob_start();
        ?>
<!DOCTYPE html>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
<title>ASATECHUB Operational Performance Report</title>
<style>
    @page {
        margin: 85px 30px 45px 30px;
    }
    body {
        font-family: "DejaVu Sans", sans-serif;
        font-size: 8.5px;
        color: <?= ExportBrandingService::COLOR_INK ?>;
        line-height: 1.35;
        margin: 0;
        padding: 0;
    }
    code {
        font-family: "DejaVu Sans Mono", monospace;
        font-size: 8px;
    }
    header {
        position: fixed;
        top: -70px;
        left: 0;
        right: 0;
        height: 52px;
        background-color: <?= ExportBrandingService::COLOR_NAVY ?>;
        color: #ffffff;
        padding: 8px 16px;
        border-radius: 4px;
    }
    .header-table {
        width: 100%;
        border-collapse: collapse;
    }
    .header-logo {
        font-size: 16px;
        font-weight: 800;
        letter-spacing: 0.05em;
        color: #ffffff;
        text-transform: uppercase;
        margin: 0;
        line-height: 1.1;
    }
    .header-tagline {
        font-size: 8px;
        color: <?= ExportBrandingService::COLOR_CYAN ?>;
        margin-top: 2px;
    }
    .header-badge {
        text-align: right;
        font-size: 9px;
        font-weight: 700;
        letter-spacing: 0.1em;
        color: <?= ExportBrandingService::COLOR_CYAN ?>;
        text-transform: uppercase;
    }
    footer {
        position: fixed;
        bottom: -30px;
        left: 0;
        right: 0;
        height: 20px;
        border-top: 1px solid <?= ExportBrandingService::COLOR_BORDER ?>;
        padding-top: 4px;
        font-size: 8px;
        color: <?= ExportBrandingService::COLOR_MUTED ?>;
    }
    .pagenum:before {
        content: counter(page);
    }
    h1.report-title {
        font-size: 18px;
        font-weight: 700;
        color: <?= ExportBrandingService::COLOR_NAVY ?>;
        margin: 0 0 2px 0;
    }
    .report-subtitle {
        font-size: 10px;
        color: <?= ExportBrandingService::COLOR_MUTED ?>;
        margin-bottom: 14px;
    }
    .kpi-row {
        width: 100%;
        margin-bottom: 16px;
    }
    .kpi-card {
        border: 1px solid <?= ExportBrandingService::COLOR_BORDER ?>;
        background-color: <?= ExportBrandingService::COLOR_SURFACE_ALT ?>;
        border-radius: 6px;
        padding: 8px 12px;
        width: 30%;
        display: inline-block;
        vertical-align: top;
        box-sizing: border-box;
    }
    .kpi-label {
        font-size: 8px;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: <?= ExportBrandingService::COLOR_MUTED ?>;
        margin-bottom: 4px;
        font-weight: 600;
    }
    .kpi-value {
        font-size: 14px;
        font-weight: 700;
        color: <?= ExportBrandingService::COLOR_NAVY ?>;
    }
    .section-title {
        font-size: 12px;
        font-weight: 700;
        color: <?= ExportBrandingService::COLOR_NAVY ?>;
        border-bottom: 2px solid <?= ExportBrandingService::COLOR_BLUE ?>;
        padding-bottom: 4px;
        margin-top: 16px;
        margin-bottom: 8px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
    }
    .toc-box {
        background-color: <?= ExportBrandingService::COLOR_SURFACE_ALT ?>;
        border-left: 3px solid <?= ExportBrandingService::COLOR_BLUE ?>;
        padding: 6px 12px;
        margin-bottom: 14px;
        font-size: 9px;
    }
    .toc-item {
        margin: 3px 0;
    }
    table.data-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 14px;
        page-break-inside: auto;
    }
    thead {
        display: table-header-group;
    }
    tfoot {
        display: table-footer-group;
    }
    tr {
        page-break-inside: avoid;
    }
    table.data-table th {
        background-color: <?= ExportBrandingService::COLOR_NAVY ?>;
        color: #ffffff;
        font-weight: 600;
        font-size: 8.5px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 5px 6px;
        text-align: left;
        border: 1px solid <?= ExportBrandingService::COLOR_NAVY ?>;
    }
    table.data-table td {
        padding: 4px 6px;
        border: 1px solid <?= ExportBrandingService::COLOR_BORDER ?>;
        font-size: 8.5px;
    }
    table.data-table tr:nth-child(even) td {
        background-color: <?= ExportBrandingService::COLOR_SURFACE_ALT ?>;
    }
    .text-right { text-align: right; }
    .text-center { text-align: center; }
    .disclosure-box {
        background-color: #F0F9FF;
        border-left: 3px solid <?= ExportBrandingService::COLOR_CYAN ?>;
        padding: 6px 10px;
        font-size: 8px;
        color: #0369A1;
        margin: 8px 0 12px 0;
        border-radius: 2px;
    }
    .warning-box {
        background-color: #FEF3C7;
        border-left: 3px solid <?= ExportBrandingService::COLOR_WARNING ?>;
        padding: 6px 10px;
        font-size: 8px;
        color: #92400E;
        margin: 8px 0 12px 0;
        border-radius: 2px;
    }
    .badge {
        display: inline-block;
        padding: 1px 5px;
        border-radius: 3px;
        font-size: 7.5px;
        font-weight: 700;
        text-transform: uppercase;
    }
    .badge-success { background: #DCFCE7; color: #166534; }
    .badge-warning { background: #FEF3C7; color: #92400E; }
    .badge-danger { background: #FEE2E2; color: #991B1B; }
    .page-break { page-break-after: always; }
</style>
</head>
<body>

<header>
    <table class="header-table">
        <tr>
            <td>
                <div class="header-logo"><?= ExportBrandingService::COMPANY_NAME ?></div>
                <div class="header-tagline"><?= ExportBrandingService::TAGLINE ?></div>
            </td>
            <td class="header-badge">
                <?= $isOwner ? 'CONFIDENTIAL • FULL FINANCIAL & OPERATIONAL REPORT' : 'CONFIDENTIAL • SALES OPERATIONAL REPORT' ?>
            </td>
        </tr>
    </table>
</header>

<footer>
    <table style="width: 100%; border: none; border-collapse: collapse; font-size: 8px; color: <?= ExportBrandingService::COLOR_MUTED ?>;">
        <tr>
            <td style="text-align: left; border: none; padding: 0;"><?= ExportBrandingService::COMPANY_NAME ?> • Authorized administrative use</td>
            <td style="text-align: right; border: none; padding: 0;">Page <span class="pagenum"></span></td>
        </tr>
    </table>
</footer>

<!-- Page 1 Title -->
<h1 class="report-title">Operational Performance Report</h1>
<div class="report-subtitle">
    Reporting Period: <?= htmlspecialchars((string) $periodLabel) ?> • Generated in WAT: <?= htmlspecialchars((string) $watTimestamp) ?> • Exported by: <?= htmlspecialchars((string) $user->name) ?>
</div>

<!-- KPI Cards -->
<table style="width: 100%; border-collapse: separate; border-spacing: 8px 0; margin-left: -8px; margin-bottom: 12px;">
    <tr>
        <td style="border: 1px solid <?= ExportBrandingService::COLOR_BORDER ?>; background: <?= ExportBrandingService::COLOR_SURFACE_ALT ?>; border-radius: 6px; padding: 8px 12px; width: 33%;">
            <div class="kpi-label">Paid Orders</div>
            <div class="kpi-value"><?= $paidOrdersFmt ?></div>
        </td>
        <td style="border: 1px solid <?= ExportBrandingService::COLOR_BORDER ?>; background: <?= ExportBrandingService::COLOR_SURFACE_ALT ?>; border-radius: 6px; padding: 8px 12px; width: 33%;">
            <div class="kpi-label">Gross Revenue</div>
            <div class="kpi-value"><?= $grossSalesFmt ?></div>
        </td>
        <td style="border: 1px solid <?= ExportBrandingService::COLOR_BORDER ?>; background: <?= ExportBrandingService::COLOR_SURFACE_ALT ?>; border-radius: 6px; padding: 8px 12px; width: 33%;">
            <div class="kpi-label">Low Stock Items</div>
            <div class="kpi-value"><?= $lowStockFmt ?></div>
        </td>
    </tr>
</table>

<!-- Report Sections Directory -->
<div class="toc-box">
    <strong>Report Sections</strong>
    <div class="toc-item">01 Executive Summary & Key Performance Indicators</div>
    <div class="toc-item">02 Sales by Category & Order Pipeline Breakdown</div>
    <div class="toc-item">03 Payment Verification & Transfer Reconciliation</div>
    <div class="toc-item">04 Inventory Availability & Low Stock Thresholds</div>
    <?php if ($isOwner): ?>
        <div class="toc-item">05 Estimated Cost & Profitability Analysis (Owner Confidential)</div>
    <?php endif; ?>
</div>

<!-- Section 01: Executive Summary -->
<div class="section-title">01 Executive Summary</div>
<table class="data-table">
    <thead>
        <tr>
            <th>Metric / Indicator</th>
            <th>Value</th>
            <th>Notes / Accounting Rule</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><strong>Paid Orders Count</strong></td>
            <td><?= $paidOrdersFmt ?></td>
            <td>Strictly includes completed orders with paid or post-paid status.</td>
        </tr>
        <tr>
            <td><strong>Gross Paid Sales</strong></td>
            <td><strong><?= $grossSalesFmt ?></strong></td>
            <td>Total settled transaction volume across all paid product orders.</td>
        </tr>
        <tr>
            <td><strong>Refund Status</strong></td>
            <td>
                <?php if ($sales['summary']['refund_status'] === 'reconciled'): ?>
                    <span class="badge badge-success">Reconciled</span>
                <?php else: ?>
                    <span class="badge badge-warning">Unreconciled</span>
                <?php endif; ?>
            </td>
            <td>
                <?= $sales['summary']['refund_status'] === 'reconciled'
                    ? 'No outstanding unverified refund deductions.'
                    : 'Refunds present but deductions cannot be verified; net sales reported as unreconciled per policy.' ?>
            </td>
        </tr>
        <tr>
            <td><strong>Net Paid Sales</strong></td>
            <td>
                <?= $sales['summary']['net_sales_kobo'] !== null ? '₦' . number_format($sales['summary']['net_sales_kobo'] / 100, 2) : '<em>Unreconciled</em>' ?>
            </td>
            <td>Realized net revenue after verified refund deductions.</td>
        </tr>
        <tr>
            <td><strong>Verified Transfers Total</strong></td>
            <td>₦<?= number_format($payments['order_payments']['verified_transfers_total_kobo'] / 100, 2) ?></td>
            <td>Total volume independently verified in bank records by staff.</td>
        </tr>
    </tbody>
</table>

<div class="disclosure-box">
    <strong>Statutory Disclosures:</strong><br>
    • <?= ExportBrandingService::DISCLOSURE_CATEGORY_ATTRIBUTION ?><br>
    • <?= ExportBrandingService::DISCLOSURE_LEDGER_SEPARATION ?>
</div>

<!-- Section 02: Sales by Category -->
<div class="section-title">02 Sales & Order Performance</div>
<table class="data-table">
    <thead>
        <tr>
            <th>Category Name</th>
            <th>Category Slug</th>
            <th class="text-right">Items Sold</th>
            <th class="text-right">Total Revenue (NGN)</th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($sales['categories'])): ?>
            <tr>
                <td colspan="4" class="text-center" style="padding: 10px; color: <?= ExportBrandingService::COLOR_MUTED ?>;">No product order transactions recorded for this reporting period.</td>
            </tr>
        <?php else: ?>
            <?php foreach ($sales['categories'] as $cat): ?>
                <tr>
                    <td><?= htmlspecialchars((string) ($cat['category_name'] ?? '')) ?></td>
                    <td><code><?= htmlspecialchars((string) ($cat['category_slug'] ?? '')) ?></code></td>
                    <td class="text-right"><?= number_format($cat['items_sold']) ?></td>
                    <td class="text-right">₦<?= number_format($cat['total_revenue_kobo'] / 100, 2) ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

<!-- Order Pipeline -->
<table class="data-table">
    <thead>
        <tr>
            <th>Order Pipeline State</th>
            <th class="text-center">Count</th>
            <th>Fulfilment Pipeline State</th>
            <th class="text-center">Count</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>Awaiting Payment</td>
            <td class="text-center"><?= $orders['payment_status_breakdown']['awaiting_payment'] ?></td>
            <td>Processing</td>
            <td class="text-center"><?= $orders['fulfilment_status_breakdown']['processing'] ?? 0 ?></td>
        </tr>
        <tr>
            <td>Verification Pending</td>
            <td class="text-center"><?= $orders['payment_status_breakdown']['verification_pending'] ?></td>
            <td>Delivered</td>
            <td class="text-center"><?= $orders['fulfilment_status_breakdown']['delivered'] ?? 0 ?></td>
        </tr>
        <tr>
            <td>Paid</td>
            <td class="text-center"><?= $orders['payment_status_breakdown']['paid'] ?></td>
            <td>Collected</td>
            <td class="text-center"><?= $orders['fulfilment_status_breakdown']['collected'] ?? 0 ?></td>
        </tr>
        <tr>
            <td>Expired (24hr Expiry)</td>
            <td class="text-center"><?= $orders['payment_status_breakdown']['expired'] ?></td>
            <td>Delayed Orders</td>
            <td class="text-center"><?= $orders['delayed_orders_count'] ?></td>
        </tr>
    </tbody>
</table>

<!-- Section 03: Payment Verification -->
<div class="section-title">03 Payment Verification</div>
<table class="data-table">
    <thead>
        <tr>
            <th>Verification Action</th>
            <th class="text-center">Count</th>
            <th>Details / Rejection Breakdown</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><span class="badge badge-success">Approved Transfers</span></td>
            <td class="text-center"><strong><?= $payments['order_payments']['verified_transfers_count'] ?></strong></td>
            <td>₦<?= number_format($payments['order_payments']['verified_transfers_total_kobo'] / 100, 2) ?> verified into company bank account.</td>
        </tr>
        <tr>
            <td><span class="badge badge-danger">Rejected Transfers</span></td>
            <td class="text-center"><strong><?= $payments['order_payments']['rejected_transfers_count'] ?></strong></td>
            <td>
                Amount Mismatch: <?= $payments['order_payments']['rejections_by_reason']['amount_mismatch'] ?> |
                Transfer Not Found: <?= $payments['order_payments']['rejections_by_reason']['transfer_not_found'] ?> |
                Receipt Unclear: <?= $payments['order_payments']['rejections_by_reason']['receipt_unclear'] ?> |
                Wrong Reference: <?= $payments['order_payments']['rejections_by_reason']['wrong_reference'] ?>
            </td>
        </tr>
    </tbody>
</table>

<?php if ($isOwner && ! empty($payments['order_payments']['staff_breakdown'])): ?>
    <table class="data-table">
        <thead>
            <tr>
                <th>Staff Member (Owner Only)</th>
                <th class="text-center">Approved</th>
                <th class="text-right">Approved Amount (NGN)</th>
                <th class="text-center">Rejected</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($payments['order_payments']['staff_breakdown'] as $sb): ?>
                <tr>
                    <td><?= htmlspecialchars((string) ($sb['staff_name'] ?? 'Staff')) ?></td>
                    <td class="text-center"><?= $sb['approved_count'] ?></td>
                    <td class="text-right">₦<?= number_format($sb['approved_amount_kobo'] / 100, 2) ?></td>
                    <td class="text-center"><?= $sb['rejected_count'] ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<!-- Section 04: Inventory & Exceptions -->
<div class="section-title">04 Inventory Availability & Low Stock</div>
<?php if (empty($inventory['items'])): ?>
    <table class="data-table">
        <tbody>
            <tr>
                <td class="text-center" style="padding: 10px; color: <?= ExportBrandingService::COLOR_MUTED ?>;">No low stock or out-of-stock products currently detected in inventory.</td>
            </tr>
        </tbody>
    </table>
<?php else: ?>
    <table class="data-table">
        <thead>
            <tr>
                <th>SKU</th>
                <th>Product Name</th>
                <th class="text-center">On Hand</th>
                <th class="text-center">Reserved</th>
                <th class="text-center">Available</th>
                <th class="text-center">Threshold</th>
                <th class="text-right">Selling Price</th>
                <?php if ($isOwner): ?>
                    <th class="text-right">Cost Price</th>
                <?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($inventory['items'] as $item): ?>
                <tr>
                    <td><code><?= htmlspecialchars((string) ($item['sku'] ?? '—')) ?></code></td>
                    <td><?= htmlspecialchars((string) ($item['name'] ?? '—')) ?></td>
                    <td class="text-center"><?= $item['on_hand'] ?></td>
                    <td class="text-center"><?= $item['reserved'] ?></td>
                    <td class="text-center"><strong><?= $item['available'] ?></strong></td>
                    <td class="text-center"><?= $item['threshold'] ?></td>
                    <td class="text-right">₦<?= number_format($item['selling_price_kobo'] / 100, 2) ?></td>
                    <?php if ($isOwner): ?>
                        <td class="text-right">
                            <?= isset($item['cost_price_kobo']) && $item['cost_price_kobo'] !== null
                                ? '₦' . number_format($item['cost_price_kobo'] / 100, 2)
                                : '<em>Unrecorded</em>' ?>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<!-- Section 05: Owner Confidential Cost & Margin -->
<?php if ($isOwner && $costMargin !== null): ?>
    <div class="page-break"></div>
    <div class="section-title">05 Estimated Cost & Profitability Analysis (Owner Confidential)</div>

    <div class="warning-box">
        <strong>Cost Basis Methodology & Limitations:</strong><br>
        <?= ExportBrandingService::DISCLOSURE_COST_BASIS_METHODOLOGY ?><br>
        Cost Basis Status: <strong><?= $costMargin['summary']['cost_basis_status'] === 'not_applicable' ? 'NOT APPLICABLE (NO PAID SALES IN PERIOD)' : strtoupper((string) $costMargin['summary']['cost_basis_status']) ?></strong>
        <?php if ($costMargin['summary']['cost_basis_status'] === 'not_applicable'): ?>
            — No qualifying paid product sales recorded in reporting period.
        <?php elseif ($costMargin['summary']['unrecorded_cost_products_count'] > 0): ?>
            — <?= $costMargin['summary']['unrecorded_cost_products_count'] ?> product(s) sold have no recorded cost price.
        <?php endif; ?>
    </div>

    <table class="data-table">
        <thead>
            <tr>
                <th>Total Revenue</th>
                <th>Total Recorded Cost</th>
                <th>Estimated Gross Profit</th>
                <th>Overall Estimated Margin</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>₦<?= number_format($costMargin['summary']['total_revenue_kobo'] / 100, 2) ?></td>
                <td>₦<?= number_format($costMargin['summary']['total_cost_kobo'] / 100, 2) ?></td>
                <td><strong>₦<?= number_format($costMargin['summary']['gross_profit_kobo'] / 100, 2) ?></strong></td>
                <td>
                    <?= $costMargin['summary']['overall_margin_percent'] !== null
                        ? number_format($costMargin['summary']['overall_margin_percent'], 2) . '%'
                        : '<em>Incomplete</em>' ?>
                </td>
            </tr>
        </tbody>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th>SKU</th>
                <th>Product Name</th>
                <th class="text-center">Units Sold</th>
                <th class="text-right">Revenue</th>
                <th class="text-right">Unit Cost</th>
                <th class="text-right">Est. Gross Profit</th>
                <th class="text-right">Est. Margin %</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($costMargin['products'])): ?>
                <tr>
                    <td colspan="7" class="text-center" style="padding: 10px; color: <?= ExportBrandingService::COLOR_MUTED ?>;">No paid product sales with cost margin calculations recorded for this reporting period.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($costMargin['products'] as $prod): ?>
                    <tr>
                        <td><code><?= htmlspecialchars((string) ($prod['sku'] ?? '—')) ?></code></td>
                        <td><?= htmlspecialchars((string) ($prod['name'] ?? '—')) ?></td>
                        <td class="text-center"><?= $prod['units_sold'] ?></td>
                        <td class="text-right">₦<?= number_format($prod['revenue_kobo'] / 100, 2) ?></td>
                        <td class="text-right">
                            <?= $prod['unit_cost_kobo'] !== null ? '₦' . number_format($prod['unit_cost_kobo'] / 100, 2) : '<em>Unrecorded</em>' ?>
                        </td>
                        <td class="text-right">
                            <?= $prod['gross_profit_kobo'] !== null ? '₦' . number_format($prod['gross_profit_kobo'] / 100, 2) : '<em>Unrecorded</em>' ?>
                        </td>
                        <td class="text-right">
                            <?= $prod['margin_percent'] !== null ? number_format($prod['margin_percent'], 2) . '%' : '<em>Unrecorded</em>' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
<?php endif; ?>

</body>
</html>
        <?php
        return ob_get_clean();
    }

    /**
     * Render the HTML template for Audit Trail PDF.
     */
    protected function renderAuditTrailHtml(User $viewer, $logs, array $filters, int $totalEvents, bool $isOwner): string
    {
        $watTimestamp = ExportBrandingService::formatWat();

        ob_start();
        ?>
<!DOCTYPE html>
<html>
<head>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
<title>ASATECHUB Audit Trail Report</title>
<style>
    @page {
        margin: 85px 30px 45px 30px;
    }
    body {
        font-family: "DejaVu Sans", sans-serif;
        font-size: 8.5px;
        color: <?= ExportBrandingService::COLOR_INK ?>;
        line-height: 1.35;
        margin: 0;
        padding: 0;
    }
    code {
        font-family: "DejaVu Sans Mono", monospace;
        font-size: 7.5px;
    }
    header {
        position: fixed;
        top: -70px;
        left: 0;
        right: 0;
        height: 52px;
        background-color: <?= ExportBrandingService::COLOR_NAVY ?>;
        color: #ffffff;
        padding: 8px 16px;
        border-radius: 4px;
    }
    .header-table { width: 100%; border-collapse: collapse; }
    .header-logo {
        font-size: 16px;
        font-weight: 800;
        letter-spacing: 0.05em;
        color: #ffffff;
        text-transform: uppercase;
        margin: 0;
        line-height: 1.1;
    }
    .header-tagline {
        font-size: 8px;
        color: <?= ExportBrandingService::COLOR_CYAN ?>;
        margin-top: 2px;
    }
    .header-badge {
        text-align: right;
        font-size: 9px;
        font-weight: 700;
        letter-spacing: 0.1em;
        color: <?= ExportBrandingService::COLOR_CYAN ?>;
        text-transform: uppercase;
    }
    footer {
        position: fixed;
        bottom: -30px;
        left: 0;
        right: 0;
        height: 20px;
        border-top: 1px solid <?= ExportBrandingService::COLOR_BORDER ?>;
        padding-top: 4px;
        font-size: 8px;
        color: <?= ExportBrandingService::COLOR_MUTED ?>;
    }
    .pagenum:before { content: counter(page); }
    h1.report-title {
        font-size: 16px;
        font-weight: 700;
        color: <?= ExportBrandingService::COLOR_NAVY ?>;
        margin: 0 0 2px 0;
    }
    .report-subtitle {
        font-size: 9px;
        color: <?= ExportBrandingService::COLOR_MUTED ?>;
        margin-bottom: 12px;
    }
    .meta-box {
        background: <?= ExportBrandingService::COLOR_SURFACE_ALT ?>;
        border: 1px solid <?= ExportBrandingService::COLOR_BORDER ?>;
        border-radius: 4px;
        padding: 6px 10px;
        margin-bottom: 12px;
        font-size: 8.5px;
    }
    table.data-table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 12px;
        page-break-inside: auto;
    }
    thead {
        display: table-header-group;
    }
    tfoot {
        display: table-footer-group;
    }
    tr {
        page-break-inside: avoid;
    }
    table.data-table th {
        background-color: <?= ExportBrandingService::COLOR_NAVY ?>;
        color: #ffffff;
        font-weight: 600;
        font-size: 8px;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        padding: 4px 5px;
        text-align: left;
        border: 1px solid <?= ExportBrandingService::COLOR_NAVY ?>;
    }
    table.data-table td {
        padding: 4px 5px;
        border: 1px solid <?= ExportBrandingService::COLOR_BORDER ?>;
        font-size: 8px;
    }
    table.data-table tr:nth-child(even) td {
        background-color: <?= ExportBrandingService::COLOR_SURFACE_ALT ?>;
    }
    .text-center { text-align: center; }
</style>
</head>
<body>

<header>
    <table class="header-table">
        <tr>
            <td>
                <div class="header-logo"><?= ExportBrandingService::COMPANY_NAME ?></div>
                <div class="header-tagline"><?= ExportBrandingService::TAGLINE ?></div>
            </td>
            <td class="header-badge">
                <?= $isOwner ? 'CONFIDENTIAL • FULL AUDIT TRAIL' : 'CONFIDENTIAL • OPERATIONAL AUDIT' ?>
            </td>
        </tr>
    </table>
</header>

<footer>
    <table style="width: 100%; border: none; border-collapse: collapse; font-size: 8px; color: <?= ExportBrandingService::COLOR_MUTED ?>;">
        <tr>
            <td style="text-align: left; border: none; padding: 0;"><?= ExportBrandingService::COMPANY_NAME ?> • Authorized administrative use</td>
            <td style="text-align: right; border: none; padding: 0;">Page <span class="pagenum"></span></td>
        </tr>
    </table>
</footer>

<h1 class="report-title">Audit Trail Report</h1>
<div class="report-subtitle">
    Generated in WAT: <?= htmlspecialchars((string) $watTimestamp) ?> • Exported by: <?= htmlspecialchars((string) $viewer->name) ?> (<?= htmlspecialchars((string) ($viewer->role?->display_name ?? 'Staff')) ?>)
</div>

<div class="meta-box">
    <strong>Filter Context & Governance:</strong><br>
    Total Matching Events: <strong><?= number_format($totalEvents) ?></strong> |
    Viewer Authority: <strong><?= $isOwner ? 'Business Owner (Full System & Raw IP Visibility)' : 'Sales Staff (Operational Events Only, IP Protected)' ?></strong><br>
    Date Filter: <?= (! empty($filters['date_from']) || ! empty($filters['date_to'])) ? htmlspecialchars((string) (($filters['date_from'] ?? 'Earliest') . ' to ' . ($filters['date_to'] ?? 'Latest'))) : 'All Historical Records' ?> |
    Action: <?= ! empty($filters['action']) ? htmlspecialchars((string) $filters['action']) : 'All' ?> |
    Staff ID: <?= ! empty($filters['staff_id']) ? htmlspecialchars((string) $filters['staff_id']) : 'All' ?><br>
    Retention Policy: <?= ExportBrandingService::DISCLOSURE_AUDIT_RETENTION ?>
</div>

<table class="data-table">
    <thead>
        <tr>
            <th style="width: 45px;">ID</th>
            <th style="width: 95px;">Timestamp (WAT)</th>
            <th style="width: 85px;">Actor</th>
            <th>Action</th>
            <th>Entity</th>
            <th style="width: 75px;">IP Address</th>
        </tr>
    </thead>
    <tbody>
        <?php if ($logs->isEmpty()): ?>
            <tr>
                <td colspan="6" class="text-center" style="padding: 14px; color: <?= ExportBrandingService::COLOR_MUTED ?>;">No audit records found matching the applied filter criteria.</td>
            </tr>
        <?php else: ?>
            <?php foreach ($logs as $log): ?>
                <?php $sanitized = $this->auditLogService->sanitizeLogForViewer($log, $viewer); ?>
                <tr>
                    <td>#<?= $sanitized['id'] ?></td>
                    <td><?= ExportBrandingService::formatWat($sanitized['created_at']) ?></td>
                    <td><?= htmlspecialchars((string) ($sanitized['actor_name'] ?? 'System')) ?></td>
                    <td><code><?= htmlspecialchars((string) $sanitized['action']) ?></code></td>
                    <td>
                        <?= htmlspecialchars((string) ($sanitized['auditable_type'] ?? '—')) ?>
                        <?= ! empty($sanitized['auditable_id']) ? '#' . htmlspecialchars((string) $sanitized['auditable_id']) : '' ?>
                    </td>
                    <td><?= htmlspecialchars((string) ($sanitized['ip_address'] ?? '—')) ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
</table>

</body>
</html>
        <?php
        return ob_get_clean();
    }
}

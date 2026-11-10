<?php

declare(strict_types=1);

namespace App\Services\Exports;

use App\Models\Order;
use App\Models\PaymentVerification;
use App\Models\User;
use App\Services\AdministrativeReportService;
use App\Services\AuditLogService;
use App\Support\SpreadsheetSanitizer;
use Carbon\Carbon;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ExcelReportExporterService
{
    public const MAX_EXPORT_RECORDS = 5000;

    public function __construct(
        protected AdministrativeReportService $reportService,
        protected AuditLogService $auditLogService
    ) {}

    /**
     * Generate branded Operational Performance Excel Workbook (.xlsx).
     * Strictly enforces Owner-only confidentiality for cost/margin sheet and columns.
     *
     * @param  array{start_date?: string|null, end_date?: string|null}  $params
     */
    public function generateOperationalReport(User $user, array $params = []): string
    {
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

        // 1. Fetch report datasets
        $salesReport = $this->reportService->getSalesReport($user, $params);
        $ordersReport = $this->reportService->getOrdersReport($user, $params);
        $paymentsReport = $this->reportService->getPaymentsReport($user, $params);
        $lowStockReport = $this->reportService->getLowStockReport($user);
        $costMarginReport = $isOwner ? $this->reportService->getCostMarginReport($user, $params) : null;

        // Capacity check across tabular datasets
        $orderCount = Order::whereBetween('created_at', [$startDate, $endDate])->count();
        $paymentCount = PaymentVerification::whereBetween('verified_at', [$startDate, $endDate])->count();
        if ($orderCount > self::MAX_EXPORT_RECORDS || $paymentCount > self::MAX_EXPORT_RECORDS) {
            $larger = max($orderCount, $paymentCount);
            throw new DomainException("Excel export exceeds the " . number_format(self::MAX_EXPORT_RECORDS) . " record safety limit ({$larger} records). Please narrow your date range.");
        }

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator(ExportBrandingService::COMPANY_NAME)
            ->setLastModifiedBy($user->name)
            ->setTitle('ASATECHUB Operational Performance Report')
            ->setSubject('Operational & Sales Performance')
            ->setDescription('Official administrative performance export from ASATECHUB platform.')
            ->setCategory('Reports');

        // ==========================================
        // SHEET 1: 01 Overview
        // ==========================================
        $sheetOverview = $spreadsheet->getActiveSheet();
        $sheetOverview->setTitle('01 Overview');
        $sheetOverview->getTabColor()->setARGB(ExportBrandingService::ARGB_NAVY);

        $this->buildOverviewSheet($sheetOverview, $user, $salesReport, $ordersReport, $paymentsReport, $lowStockReport, $costMarginReport, $startDate, $endDate);

        // ==========================================
        // SHEET 2: 02 Sales by Category
        // ==========================================
        $sheetSales = $spreadsheet->createSheet();
        $sheetSales->setTitle('02 Sales by Category');
        $sheetSales->getTabColor()->setARGB(ExportBrandingService::ARGB_BLUE);
        $this->buildSalesSheet($sheetSales, $salesReport);

        // ==========================================
        // SHEET 3: 03 Orders & Fulfilment
        // ==========================================
        $sheetOrders = $spreadsheet->createSheet();
        $sheetOrders->setTitle('03 Orders');
        $sheetOrders->getTabColor()->setARGB(ExportBrandingService::ARGB_BLUE);
        $this->buildOrdersSheet($sheetOrders, $startDate, $endDate);

        // ==========================================
        // SHEET 4: 04 Payment Verifications
        // ==========================================
        $sheetPayments = $spreadsheet->createSheet();
        $sheetPayments->setTitle('04 Payments');
        $sheetPayments->getTabColor()->setARGB(ExportBrandingService::ARGB_BLUE);
        $this->buildPaymentsSheet($sheetPayments, $startDate, $endDate, $isOwner);

        // ==========================================
        // SHEET 5: 05 Low Stock Inventory
        // ==========================================
        $sheetInventory = $spreadsheet->createSheet();
        $sheetInventory->setTitle('05 Inventory');
        $sheetInventory->getTabColor()->setARGB(ExportBrandingService::ARGB_BLUE);
        $this->buildInventorySheet($sheetInventory, $lowStockReport, $isOwner);

        // ==========================================
        // SHEET 6: 06 Cost & Margin (OWNER ONLY)
        // ==========================================
        if ($isOwner && $costMarginReport !== null) {
            $sheetMargin = $spreadsheet->createSheet();
            $sheetMargin->setTitle('06 Cost & Margin');
            $sheetMargin->getTabColor()->setARGB(ExportBrandingService::ARGB_CYAN);
            $this->buildCostMarginSheet($sheetMargin, $costMarginReport);
        }

        // Return to first sheet
        $spreadsheet->setActiveSheetIndex(0);

        return $this->writeSpreadsheetToString($spreadsheet);
    }

    /**
     * Generate branded Audit Trail Excel Workbook (.xlsx).
     *
     * @param  array{staff_id?: int|null, action?: string|null, search?: string|null, date_from?: string|null, date_to?: string|null}  $filters
     */
    public function generateAuditTrailReport(User $viewer, array $filters = []): string
    {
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
            throw new DomainException("Excel export exceeds the " . number_format(self::MAX_EXPORT_RECORDS) . " record safety limit ({$count} records). Please narrow your filters.");
        }

        $logs = $query->with('user:id,name,email')->orderByDesc('id')->get();

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator(ExportBrandingService::COMPANY_NAME)
            ->setLastModifiedBy($viewer->name)
            ->setTitle('ASATECHUB Audit Trail Report')
            ->setSubject('System Audit Log Events')
            ->setDescription('Official administrative audit trail export from ASATECHUB platform.')
            ->setCategory('Audit');

        // Sheet 1: 01 Overview & Filters
        $sheetOverview = $spreadsheet->getActiveSheet();
        $sheetOverview->setTitle('01 Overview');
        $sheetOverview->getTabColor()->setARGB(ExportBrandingService::ARGB_NAVY);

        $this->buildAuditOverviewSheet($sheetOverview, $viewer, $filters, $count);

        // Sheet 2: 02 Audit Events
        $sheetEvents = $spreadsheet->createSheet();
        $sheetEvents->setTitle('02 Audit Events');
        $sheetEvents->getTabColor()->setARGB(ExportBrandingService::ARGB_BLUE);
        $this->buildAuditEventsSheet($sheetEvents, $logs, $viewer);

        // Sheet 3: 03 Event Details
        $sheetDetails = $spreadsheet->createSheet();
        $sheetDetails->setTitle('03 Event Details');
        $sheetDetails->getTabColor()->setARGB(ExportBrandingService::ARGB_CYAN);
        $this->buildAuditEventDetailsSheet($sheetDetails, $logs, $viewer);

        $spreadsheet->setActiveSheetIndex(0);

        return $this->writeSpreadsheetToString($spreadsheet);
    }

    /**
     * Build the Overview sheet for Operational Report.
     */
    protected function buildOverviewSheet(
        Worksheet $sheet,
        User $user,
        array $sales,
        array $orders,
        array $payments,
        array $inventory,
        ?array $costMargin,
        Carbon $startDate,
        Carbon $endDate
    ): void {
        // Row 1: Brand Banner
        $sheet->mergeCells('A1:F1');
        $sheet->setCellValue('A1', ExportBrandingService::COMPANY_NAME . ' — Operational Performance Report');
        $this->styleBannerRow($sheet, 'A1:F1', ExportBrandingService::ARGB_NAVY, 14);

        // Row 2: Tagline
        $sheet->mergeCells('A2:F2');
        $sheet->setCellValue('A2', ExportBrandingService::TAGLINE . ' | Kaduna State, Nigeria');
        $sheet->getStyle('A2:F2')->getFont()->setSize(10)->setItalic(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_MUTED));

        // Metadata block (A4:B9)
        $meta = [
            ['Reporting Period:', $startDate->toDateString() . ' to ' . $endDate->toDateString()],
            ['Generated At:', ExportBrandingService::formatWat()],
            ['Exported By:', $user->name . ' (' . ($user->role?->display_name ?? ucfirst($user->role?->name ?? 'Staff')) . ')'],
            ['Classification:', $user->isOwner() ? 'CONFIDENTIAL — FULL FINANCIAL & OPERATIONAL REPORT' : 'CONFIDENTIAL — SALES OPERATIONAL REPORT'],
            ['Attribution Policy:', 'Current Category Attribution'],
            ['Audit Retention:', 'Under Review (Preservation Active; No Automated Pruning)'],
        ];

        $rowNum = 4;
        foreach ($meta as [$label, $val]) {
            $sheet->setCellValue("A{$rowNum}", $label);
            $sheet->setCellValue("B{$rowNum}", SpreadsheetSanitizer::sanitizeCell($val));
            $sheet->getStyle("A{$rowNum}")->getFont()->setBold(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_INK));
            $rowNum++;
        }

        // Row 11: KPI Summary Heading
        $rowNum = 11;
        $sheet->mergeCells("A{$rowNum}:D{$rowNum}");
        $sheet->setCellValue("A{$rowNum}", 'Key Performance Indicators (Paid Orders Only)');
        $this->styleSectionHeader($sheet, "A{$rowNum}:D{$rowNum}");

        // KPI Table (A12:B17)
        $rowNum = 12;
        $kpis = [
            ['Paid Orders Count', $sales['summary']['paid_orders_count'], DataType::TYPE_NUMERIC, '#,##0'],
            ['Gross Paid Sales (NGN)', $sales['summary']['gross_paid_sales_kobo'] / 100, DataType::TYPE_NUMERIC, '"₦"#,##0.00'],
            ['Refund Status', strtoupper((string) $sales['summary']['refund_status']), DataType::TYPE_STRING, null],
            ['Net Paid Sales (NGN)', $sales['summary']['net_sales_kobo'] !== null ? $sales['summary']['net_sales_kobo'] / 100 : 'Unreconciled', DataType::TYPE_STRING, null],
            ['Low Stock Products Count', $inventory['total_low_stock_count'], DataType::TYPE_NUMERIC, '#,##0'],
            ['Verified Bank Transfers (NGN)', $payments['order_payments']['verified_transfers_total_kobo'] / 100, DataType::TYPE_NUMERIC, '"₦"#,##0.00'],
        ];

        if ($user->isOwner() && $costMargin !== null) {
            $kpis[] = ['Cost Basis Status', strtoupper((string) $costMargin['summary']['cost_basis_status']), DataType::TYPE_STRING, null];
            $kpis[] = ['Total Recorded Cost (NGN)', $costMargin['summary']['total_cost_kobo'] / 100, DataType::TYPE_NUMERIC, '"₦"#,##0.00'];
            $kpis[] = ['Estimated Gross Profit (NGN)', $costMargin['summary']['gross_profit_kobo'] / 100, DataType::TYPE_NUMERIC, '"₦"#,##0.00'];
            $kpis[] = ['Overall Estimated Margin %', $costMargin['summary']['overall_margin_percent'] !== null ? ($costMargin['summary']['overall_margin_percent'] / 100) : 'Incomplete', DataType::TYPE_NUMERIC, '0.00%'];
        }

        foreach ($kpis as [$kpiLabel, $val, $type, $fmt]) {
            $sheet->setCellValue("A{$rowNum}", $kpiLabel);
            $sheet->getStyle("A{$rowNum}")->getFont()->setBold(true);

            if ($type === DataType::TYPE_NUMERIC && is_numeric($val)) {
                $sheet->setCellValueExplicit("B{$rowNum}", $val, DataType::TYPE_NUMERIC);
                if ($fmt) {
                    $sheet->getStyle("B{$rowNum}")->getNumberFormat()->setFormatCode($fmt);
                }
            } else {
                $sheet->setCellValue("B{$rowNum}", SpreadsheetSanitizer::sanitizeCell($val));
            }

            $this->applyBorderRow($sheet, "A{$rowNum}:B{$rowNum}");
            $rowNum++;
        }

        // Disclosures Section
        $rowNum += 2;
        $sheet->mergeCells("A{$rowNum}:F{$rowNum}");
        $sheet->setCellValue("A{$rowNum}", 'Statutory Disclosures & Financial Methodology');
        $this->styleSectionHeader($sheet, "A{$rowNum}:F{$rowNum}");
        $rowNum++;

        $disclosures = [
            ['Category Attribution Policy', ExportBrandingService::DISCLOSURE_CATEGORY_ATTRIBUTION],
            ['Cost Basis Methodology', ExportBrandingService::DISCLOSURE_COST_BASIS_METHODOLOGY],
            ['Payment Ledger Separation', ExportBrandingService::DISCLOSURE_LEDGER_SEPARATION],
        ];

        foreach ($disclosures as [$dTitle, $dText]) {
            $sheet->setCellValue("A{$rowNum}", $dTitle);
            $sheet->getStyle("A{$rowNum}")->getFont()->setBold(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_BLUE));
            $sheet->mergeCells("B{$rowNum}:F{$rowNum}");
            $sheet->setCellValue("B{$rowNum}", $dText);
            $sheet->getStyle("B{$rowNum}")->getAlignment()->setWrapText(true);
            $rowNum++;
        }

        $this->autoFitColumns($sheet, ['A', 'B']);
    }

    /**
     * Build the Sales by Category sheet.
     */
    protected function buildSalesSheet(Worksheet $sheet, array $salesReport): void
    {
        // Title Banner
        $sheet->mergeCells('A1:E1');
        $sheet->setCellValue('A1', 'Sales by Category (Paid Orders Only)');
        $this->styleBannerRow($sheet, 'A1:E1', ExportBrandingService::ARGB_NAVY, 12);

        // Disclosure banner
        $sheet->mergeCells('A2:E2');
        $sheet->setCellValue('A2', ExportBrandingService::DISCLOSURE_CATEGORY_ATTRIBUTION);
        $sheet->getStyle('A2:E2')->getFont()->setSize(9)->setItalic(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_MUTED));
        $sheet->getStyle('A2:E2')->getAlignment()->setWrapText(true);

        // Table Header
        $headers = ['Category ID', 'Category Name', 'Category Slug', 'Items Sold', 'Total Revenue (NGN)'];
        $cols = ['A', 'B', 'C', 'D', 'E'];
        foreach ($headers as $idx => $h) {
            $cell = $cols[$idx] . '4';
            $sheet->setCellValue($cell, $h);
        }
        $this->styleTableHeader($sheet, 'A4:E4');
        $sheet->freezePane('A5');
        $sheet->setAutoFilter('A4:E4');

        $row = 5;
        foreach ($salesReport['categories'] as $cat) {
            $sheet->setCellValueExplicit("A{$row}", $cat['category_id'], DataType::TYPE_NUMERIC);
            $sheet->setCellValue("B{$row}", SpreadsheetSanitizer::sanitizeCell($cat['category_name']));
            $sheet->setCellValue("C{$row}", SpreadsheetSanitizer::sanitizeCell($cat['category_slug']));
            $sheet->setCellValueExplicit("D{$row}", $cat['items_sold'], DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("E{$row}", $cat['total_revenue_kobo'] / 100, DataType::TYPE_NUMERIC);
            $sheet->getStyle("E{$row}")->getNumberFormat()->setFormatCode('"₦"#,##0.00');

            if ($row % 2 === 0) {
                $sheet->getStyle("A{$row}:E{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(ExportBrandingService::ARGB_SURFACE_ALT);
            }
            $this->applyBorderRow($sheet, "A{$row}:E{$row}");
            $row++;
        }

        // Summary Total Row
        if ($row > 5) {
            $lastDataRow = $row - 1;
            $sheet->setCellValue("A{$row}", 'Total');
            $sheet->setCellValue("D{$row}", "=SUM(D5:D{$lastDataRow})");
            $sheet->setCellValue("E{$row}", "=SUM(E5:E{$lastDataRow})");
            $sheet->getStyle("E{$row}")->getNumberFormat()->setFormatCode('"₦"#,##0.00');
            $sheet->getStyle("A{$row}:E{$row}")->getFont()->setBold(true);
            $this->applyBorderRow($sheet, "A{$row}:E{$row}", true);
        }

        $this->autoFitColumns($sheet, $cols);
    }

    /**
     * Build the Orders sheet.
     */
    protected function buildOrdersSheet(Worksheet $sheet, Carbon $startDate, Carbon $endDate): void
    {
        $sheet->mergeCells('A1:J1');
        $sheet->setCellValue('A1', 'Orders & Fulfilment Pipeline (' . $startDate->toDateString() . ' to ' . $endDate->toDateString() . ')');
        $this->styleBannerRow($sheet, 'A1:J1', ExportBrandingService::ARGB_NAVY, 12);

        $headers = [
            'Order Reference', 'Customer Name', 'Customer Email', 'Customer Phone',
            'Payment Status', 'Fulfilment Status', 'Fulfilment Type', 'Delayed?',
            'Total Amount (NGN)', 'Created At (WAT)',
        ];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J'];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . '3', $h);
        }
        $this->styleTableHeader($sheet, 'A3:J3');
        $sheet->freezePane('A4');
        $sheet->setAutoFilter('A3:J3');

        $orders = Order::whereBetween('created_at', [$startDate, $endDate])->orderByDesc('created_at')->get();
        $row = 4;
        foreach ($orders as $order) {
            $sheet->setCellValueExplicit("A{$row}", SpreadsheetSanitizer::sanitizeCell($order->reference), DataType::TYPE_STRING);
            $sheet->setCellValue("B{$row}", SpreadsheetSanitizer::sanitizeCell($order->customer_name));
            $sheet->setCellValue("C{$row}", SpreadsheetSanitizer::sanitizeCell($order->customer_email));
            $sheet->setCellValue("D{$row}", SpreadsheetSanitizer::sanitizeCell($order->customer_phone ?? '—'));
            $sheet->setCellValue("E{$row}", strtoupper((string) $order->payment_status));
            $sheet->setCellValue("F{$row}", strtoupper((string) $order->fulfilment_status));
            $sheet->setCellValue("G{$row}", ucfirst((string) $order->fulfilment_type));
            $sheet->setCellValue("H{$row}", $order->is_delayed ? 'YES' : 'NO');
            $sheet->setCellValueExplicit("I{$row}", $order->total_amount_kobo / 100, DataType::TYPE_NUMERIC);
            $sheet->getStyle("I{$row}")->getNumberFormat()->setFormatCode('"₦"#,##0.00');
            $sheet->setCellValue("J{$row}", ExportBrandingService::formatWat($order->created_at));

            if ($row % 2 === 0) {
                $sheet->getStyle("A{$row}:J{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(ExportBrandingService::ARGB_SURFACE_ALT);
            }
            $this->applyBorderRow($sheet, "A{$row}:J{$row}");
            $row++;
        }

        $this->autoFitColumns($sheet, $cols);
    }

    /**
     * Build the Payments sheet.
     */
    protected function buildPaymentsSheet(Worksheet $sheet, Carbon $startDate, Carbon $endDate, bool $isOwner): void
    {
        $sheet->mergeCells('A1:H1');
        $sheet->setCellValue('A1', 'Payment Verifications — Manual Bank Transfers (' . $startDate->toDateString() . ' to ' . $endDate->toDateString() . ')');
        $this->styleBannerRow($sheet, 'A1:H1', ExportBrandingService::ARGB_NAVY, 12);

        $sheet->mergeCells('A2:H2');
        $sheet->setCellValue('A2', ExportBrandingService::DISCLOSURE_LEDGER_SEPARATION);
        $sheet->getStyle('A2:H2')->getFont()->setSize(9)->setItalic(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_MUTED));

        $headers = [
            'Verification ID', 'Order Reference', 'Customer Name', 'Action',
            'Verified Amount (NGN)', 'Rejection Reason', 'Verified At (WAT)', 'Verifying Staff',
        ];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . '4', $h);
        }
        $this->styleTableHeader($sheet, 'A4:H4');
        $sheet->freezePane('A5');
        $sheet->setAutoFilter('A4:H4');

        $verifications = PaymentVerification::with(['order:id,reference,customer_name', 'staff:id,name'])
            ->whereBetween('verified_at', [$startDate, $endDate])
            ->orderByDesc('verified_at')
            ->get();

        $row = 5;
        foreach ($verifications as $v) {
            $sheet->setCellValueExplicit("A{$row}", $v->id, DataType::TYPE_NUMERIC);
            $sheet->setCellValue("B{$row}", SpreadsheetSanitizer::sanitizeCell($v->order?->reference ?? '—'));
            $sheet->setCellValue("C{$row}", SpreadsheetSanitizer::sanitizeCell($v->order?->customer_name ?? '—'));
            $sheet->setCellValue("D{$row}", strtoupper((string) $v->action));
            $sheet->setCellValueExplicit("E{$row}", $v->verified_amount_kobo / 100, DataType::TYPE_NUMERIC);
            $sheet->getStyle("E{$row}")->getNumberFormat()->setFormatCode('"₦"#,##0.00');
            $sheet->setCellValue("F{$row}", SpreadsheetSanitizer::sanitizeCell($v->rejection_reason ?? '—'));
            $sheet->setCellValue("G{$row}", ExportBrandingService::formatWat($v->verified_at));
            $sheet->setCellValue("H{$row}", $isOwner ? SpreadsheetSanitizer::sanitizeCell($v->staff?->name ?? 'System') : '[PROTECTED]');

            if ($row % 2 === 0) {
                $sheet->getStyle("A{$row}:H{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(ExportBrandingService::ARGB_SURFACE_ALT);
            }
            $this->applyBorderRow($sheet, "A{$row}:H{$row}");
            $row++;
        }

        $this->autoFitColumns($sheet, $cols);
    }

    /**
     * Build the Low Stock Inventory sheet.
     */
    protected function buildInventorySheet(Worksheet $sheet, array $lowStockReport, bool $isOwner): void
    {
        $cols = $isOwner ? ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'] : ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
        $lastCol = end($cols);

        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->setCellValue('A1', 'Low Stock & Inventory Availability Report');
        $this->styleBannerRow($sheet, "A1:{$lastCol}1", ExportBrandingService::ARGB_NAVY, 12);

        $headers = [
            'SKU', 'Product Name', 'On Hand', 'Reserved', 'Available',
            'Threshold', 'Status Badge', 'Selling Price (NGN)',
        ];
        if ($isOwner) {
            $headers[] = 'Cost Price (NGN)';
        }

        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . '3', $h);
        }
        $this->styleTableHeader($sheet, "A3:{$lastCol}3");
        $sheet->freezePane('A4');
        $sheet->setAutoFilter("A3:{$lastCol}3");

        $row = 4;
        foreach ($lowStockReport['items'] as $item) {
            $sheet->setCellValueExplicit("A{$row}", SpreadsheetSanitizer::sanitizeCell($item['sku']), DataType::TYPE_STRING);
            $sheet->setCellValue("B{$row}", SpreadsheetSanitizer::sanitizeCell($item['name']));
            $sheet->setCellValueExplicit("C{$row}", $item['on_hand'], DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("D{$row}", $item['reserved'], DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("E{$row}", $item['available'], DataType::TYPE_NUMERIC);
            $sheet->setCellValueExplicit("F{$row}", $item['threshold'], DataType::TYPE_NUMERIC);
            $sheet->setCellValue("G{$row}", strtoupper((string) $item['status_badge']));
            $sheet->setCellValueExplicit("H{$row}", $item['selling_price_kobo'] / 100, DataType::TYPE_NUMERIC);
            $sheet->getStyle("H{$row}")->getNumberFormat()->setFormatCode('"₦"#,##0.00');

            if ($isOwner) {
                if (isset($item['cost_price_kobo']) && $item['cost_price_kobo'] !== null) {
                    $sheet->setCellValueExplicit("I{$row}", $item['cost_price_kobo'] / 100, DataType::TYPE_NUMERIC);
                    $sheet->getStyle("I{$row}")->getNumberFormat()->setFormatCode('"₦"#,##0.00');
                } else {
                    $sheet->setCellValue("I{$row}", 'Unrecorded');
                }
            }

            if ($row % 2 === 0) {
                $sheet->getStyle("A{$row}:{$lastCol}{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(ExportBrandingService::ARGB_SURFACE_ALT);
            }
            $this->applyBorderRow($sheet, "A{$row}:{$lastCol}{$row}");
            $row++;
        }

        $this->autoFitColumns($sheet, $cols);
    }

    /**
     * Build the Owner-only Cost & Margin sheet.
     */
    protected function buildCostMarginSheet(Worksheet $sheet, array $costMarginReport): void
    {
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'];
        $sheet->mergeCells('A1:I1');
        $sheet->setCellValue('A1', 'Estimated Cost & Margin Report (Owner Confidential)');
        $this->styleBannerRow($sheet, 'A1:I1', ExportBrandingService::ARGB_NAVY, 12);

        $sheet->mergeCells('A2:I2');
        $sheet->setCellValue('A2', ExportBrandingService::DISCLOSURE_COST_BASIS_METHODOLOGY);
        $sheet->getStyle('A2:I2')->getFont()->setSize(9)->setItalic(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_MUTED));
        $sheet->getStyle('A2:I2')->getAlignment()->setWrapText(true);

        $headers = [
            'SKU', 'Product Name', 'Cost Basis Status', 'Units Sold',
            'Total Revenue (NGN)', 'Unit Cost (NGN)', 'Total Cost (NGN)',
            'Estimated Gross Profit (NGN)', 'Estimated Margin %',
        ];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . '4', $h);
        }
        $this->styleTableHeader($sheet, 'A4:I4');
        $sheet->freezePane('A5');
        $sheet->setAutoFilter('A4:I4');

        $row = 5;
        if (empty($costMarginReport['products'])) {
            $sheet->mergeCells("A5:I5");
            $sheet->setCellValue("A5", "Cost basis not applicable — no paid product sales recorded in reporting period.");
            $sheet->getStyle("A5")->getFont()->setItalic(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_MUTED));
            $sheet->getStyle("A5")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $this->applyBorderRow($sheet, "A5:I5");
        } else {
            foreach ($costMarginReport['products'] as $prod) {
                $isRecorded = $prod['cost_basis_status'] === 'recorded';

                $sheet->setCellValueExplicit("A{$row}", SpreadsheetSanitizer::sanitizeCell($prod['sku']), DataType::TYPE_STRING);
                $sheet->setCellValue("B{$row}", SpreadsheetSanitizer::sanitizeCell($prod['name']));
                $sheet->setCellValue("C{$row}", strtoupper((string) $prod['cost_basis_status']));
                $sheet->setCellValueExplicit("D{$row}", $prod['units_sold'], DataType::TYPE_NUMERIC);
                $sheet->setCellValueExplicit("E{$row}", $prod['revenue_kobo'] / 100, DataType::TYPE_NUMERIC);
                $sheet->getStyle("E{$row}")->getNumberFormat()->setFormatCode('"₦"#,##0.00');

                if ($isRecorded && $prod['unit_cost_kobo'] !== null) {
                    $sheet->setCellValueExplicit("F{$row}", $prod['unit_cost_kobo'] / 100, DataType::TYPE_NUMERIC);
                    $sheet->getStyle("F{$row}")->getNumberFormat()->setFormatCode('"₦"#,##0.00');
                    $sheet->setCellValueExplicit("G{$row}", $prod['total_cost_kobo'] / 100, DataType::TYPE_NUMERIC);
                    $sheet->getStyle("G{$row}")->getNumberFormat()->setFormatCode('"₦"#,##0.00');
                    $sheet->setCellValueExplicit("H{$row}", $prod['gross_profit_kobo'] / 100, DataType::TYPE_NUMERIC);
                    $sheet->getStyle("H{$row}")->getNumberFormat()->setFormatCode('"₦"#,##0.00');
                    $sheet->setCellValueExplicit("I{$row}", $prod['margin_percent'] / 100, DataType::TYPE_NUMERIC);
                    $sheet->getStyle("I{$row}")->getNumberFormat()->setFormatCode('0.00%');
                } else {
                    $sheet->setCellValue("F{$row}", 'Unrecorded');
                    $sheet->setCellValue("G{$row}", 'Unrecorded');
                    $sheet->setCellValue("H{$row}", 'Unrecorded');
                    $sheet->setCellValue("I{$row}", 'Unrecorded');
                }

                if ($row % 2 === 0) {
                    $sheet->getStyle("A{$row}:I{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(ExportBrandingService::ARGB_SURFACE_ALT);
                }
                $this->applyBorderRow($sheet, "A{$row}:I{$row}");
                $row++;
            }
        }

        $this->autoFitColumns($sheet, $cols);
    }

    /**
     * Build the Audit Overview sheet.
     */
    protected function buildAuditOverviewSheet(Worksheet $sheet, User $viewer, array $filters, int $totalEvents): void
    {
        $sheet->mergeCells('A1:F1');
        $sheet->setCellValue('A1', ExportBrandingService::COMPANY_NAME . ' — Audit Trail Report');
        $this->styleBannerRow($sheet, 'A1:F1', ExportBrandingService::ARGB_NAVY, 14);

        $sheet->mergeCells('A2:F2');
        $sheet->setCellValue('A2', ExportBrandingService::TAGLINE . ' | ' . ExportBrandingService::LOCATION);
        $sheet->getStyle('A2:F2')->getFont()->setSize(10)->setItalic(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_MUTED));

        $meta = [
            ['Generated At:', ExportBrandingService::formatWat()],
            ['Exported By:', $viewer->name . ' (' . ($viewer->role?->display_name ?? 'Staff') . ')'],
            ['Viewer Role Authority:', $viewer->isOwner() ? 'Business Owner (Full Audit Trail & Raw IP Visibility)' : 'Sales Staff (Operational Events Only, IP Protected)'],
            ['Total Matching Events:', number_format($totalEvents)],
            ['Date Range Filter:', (! empty($filters['date_from']) || ! empty($filters['date_to'])) ? ($filters['date_from'] ?? 'Earliest') . ' to ' . ($filters['date_to'] ?? 'Latest') : 'All Historical Records'],
            ['Staff Filter:', ! empty($filters['staff_id']) ? "Staff ID #{$filters['staff_id']}" : 'All Authorized Staff'],
            ['Action Filter:', ! empty($filters['action']) ? $filters['action'] : 'All Actions'],
            ['Search Filter:', ! empty($filters['search']) ? $filters['search'] : 'None'],
            ['Retention Policy:', ExportBrandingService::DISCLOSURE_AUDIT_RETENTION],
        ];

        $rowNum = 4;
        foreach ($meta as [$label, $val]) {
            $sheet->setCellValue("A{$rowNum}", $label);
            $sheet->setCellValue("B{$rowNum}", SpreadsheetSanitizer::sanitizeCell($val));
            $sheet->getStyle("A{$rowNum}")->getFont()->setBold(true)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_INK));
            $rowNum++;
        }

        $this->autoFitColumns($sheet, ['A', 'B']);
    }

    /**
     * Build the Audit Events sheet.
     */
    protected function buildAuditEventsSheet(Worksheet $sheet, $logs, User $viewer): void
    {
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
        $sheet->mergeCells('A1:H1');
        $sheet->setCellValue('A1', 'Audit Trail Events Log');
        $this->styleBannerRow($sheet, 'A1:H1', ExportBrandingService::ARGB_NAVY, 12);

        $headers = [
            'Audit ID', 'Timestamp (WAT)', 'Actor Name', 'Actor Email',
            'Action', 'Entity Type', 'Entity ID', 'IP Address',
        ];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . '3', $h);
        }
        $this->styleTableHeader($sheet, 'A3:H3');
        $sheet->freezePane('A4');
        $sheet->setAutoFilter('A3:H3');

        $row = 4;
        foreach ($logs as $log) {
            $sanitized = $this->auditLogService->sanitizeLogForViewer($log, $viewer);

            $sheet->setCellValueExplicit("A{$row}", $sanitized['id'], DataType::TYPE_NUMERIC);
            $sheet->setCellValue("B{$row}", ExportBrandingService::formatWat($sanitized['created_at']));
            $sheet->setCellValue("C{$row}", SpreadsheetSanitizer::sanitizeCell($sanitized['actor_name'] ?? 'System'));
            $sheet->setCellValue("D{$row}", SpreadsheetSanitizer::sanitizeCell($sanitized['actor_email'] ?? '—'));
            $sheet->setCellValue("E{$row}", SpreadsheetSanitizer::sanitizeCell($sanitized['action']));
            $sheet->setCellValue("F{$row}", SpreadsheetSanitizer::sanitizeCell($sanitized['auditable_type'] ?? '—'));
            $sheet->setCellValue("G{$row}", SpreadsheetSanitizer::sanitizeCell($sanitized['auditable_id'] ?? '—'));
            $sheet->setCellValue("H{$row}", SpreadsheetSanitizer::sanitizeCell($sanitized['ip_address'] ?? '—'));

            if ($row % 2 === 0) {
                $sheet->getStyle("A{$row}:H{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(ExportBrandingService::ARGB_SURFACE_ALT);
            }
            $this->applyBorderRow($sheet, "A{$row}:H{$row}");
            $row++;
        }

        $this->autoFitColumns($sheet, $cols);
    }

    /**
     * Build the Audit Event Details sheet.
     */
    protected function buildAuditEventDetailsSheet(Worksheet $sheet, $logs, User $viewer): void
    {
        $cols = ['A', 'B', 'C', 'D', 'E', 'F'];
        $sheet->mergeCells('A1:F1');
        $sheet->setCellValue('A1', 'Audit Event Payload Inspection (Old vs New Values)');
        $this->styleBannerRow($sheet, 'A1:F1', ExportBrandingService::ARGB_NAVY, 12);

        $headers = ['Audit ID', 'Action', 'Timestamp (WAT)', 'Field / Attribute', 'Old Value (Redacted)', 'New Value (Redacted)'];
        foreach ($headers as $idx => $h) {
            $sheet->setCellValue($cols[$idx] . '3', $h);
        }
        $this->styleTableHeader($sheet, 'A3:F3');
        $sheet->freezePane('A4');
        $sheet->setAutoFilter('A3:F3');

        $row = 4;
        foreach ($logs as $log) {
            $sanitized = $this->auditLogService->sanitizeLogForViewer($log, $viewer);
            $old = $sanitized['old_values'] ?? [];
            $new = $sanitized['new_values'] ?? [];

            $allKeys = array_unique(array_merge(array_keys($old ?: []), array_keys($new ?: [])));

            if (empty($allKeys)) {
                $sheet->setCellValueExplicit("A{$row}", $sanitized['id'], DataType::TYPE_NUMERIC);
                $sheet->setCellValue("B{$row}", SpreadsheetSanitizer::sanitizeCell($sanitized['action']));
                $sheet->setCellValue("C{$row}", ExportBrandingService::formatWat($sanitized['created_at']));
                $sheet->setCellValue("D{$row}", '—');
                $sheet->setCellValue("E{$row}", '—');
                $sheet->setCellValue("F{$row}", '—');
                $this->applyBorderRow($sheet, "A{$row}:F{$row}");
                $row++;
                continue;
            }

            foreach ($allKeys as $key) {
                $oldVal = isset($old[$key]) ? (is_array($old[$key]) ? json_encode($old[$key]) : (string) $old[$key]) : '—';
                $newVal = isset($new[$key]) ? (is_array($new[$key]) ? json_encode($new[$key]) : (string) $new[$key]) : '—';

                $sheet->setCellValueExplicit("A{$row}", $sanitized['id'], DataType::TYPE_NUMERIC);
                $sheet->setCellValue("B{$row}", SpreadsheetSanitizer::sanitizeCell($sanitized['action']));
                $sheet->setCellValue("C{$row}", ExportBrandingService::formatWat($sanitized['created_at']));
                $sheet->setCellValue("D{$row}", SpreadsheetSanitizer::sanitizeCell((string) $key));
                $sheet->setCellValue("E{$row}", SpreadsheetSanitizer::sanitizeCell($oldVal));
                $sheet->setCellValue("F{$row}", SpreadsheetSanitizer::sanitizeCell($newVal));

                if ($row % 2 === 0) {
                    $sheet->getStyle("A{$row}:F{$row}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(ExportBrandingService::ARGB_SURFACE_ALT);
                }
                $this->applyBorderRow($sheet, "A{$row}:F{$row}");
                $row++;
            }
        }

        $this->autoFitColumns($sheet, $cols);
    }

    /**
     * Helper to style a top banner row.
     */
    protected function styleBannerRow(Worksheet $sheet, string $range, string $argbColor, int $fontSize = 12): void
    {
        $style = $sheet->getStyle($range);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB($argbColor);
        $style->getFont()->setBold(true)->setSize($fontSize)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_WHITE));
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(1)->setRowHeight(32);
    }

    /**
     * Helper to style a section sub-header.
     */
    protected function styleSectionHeader(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(ExportBrandingService::ARGB_SURFACE_ALT);
        $style->getFont()->setBold(true)->setSize(11)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_NAVY));
        $style->getBorders()->getBottom()->setBorderStyle(Border::BORDER_MEDIUM)->getColor()->setARGB(ExportBrandingService::ARGB_BLUE);
    }

    /**
     * Helper to style table header rows.
     */
    protected function styleTableHeader(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(ExportBrandingService::ARGB_NAVY);
        $style->getFont()->setBold(true)->setSize(10)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_WHITE));
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }

    /**
     * Helper to apply subtle cell borders.
     */
    protected function applyBorderRow(Worksheet $sheet, string $range, bool $isTopMedium = false): void
    {
        $style = $sheet->getStyle($range);
        $borders = $style->getBorders();
        $borderColor = new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_BORDER);

        $borders->getBottom()->setBorderStyle(Border::BORDER_THIN)->setColor($borderColor);
        if ($isTopMedium) {
            $borders->getTop()->setBorderStyle(Border::BORDER_MEDIUM)->setColor(new \PhpOffice\PhpSpreadsheet\Style\Color(ExportBrandingService::ARGB_NAVY));
        }
    }

    /**
     * Auto-fit column widths with a minimum width safeguard.
     */
    protected function autoFitColumns(Worksheet $sheet, array $cols): void
    {
        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }

    /**
     * Write PhpSpreadsheet to in-memory string.
     */
    protected function writeSpreadsheetToString(Spreadsheet $spreadsheet): string
    {
        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        $content = ob_get_clean();

        return $content ?: '';
    }
}

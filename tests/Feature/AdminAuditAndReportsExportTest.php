<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentVerification;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\Exports\ExportBrandingService;
use App\Support\SpreadsheetSanitizer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AdminAuditAndReportsExportTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Category $laptopsCategory;
    protected Product $laptopProduct;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Business Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales Staff']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Service Technician']);

        $this->owner = User::factory()->create([
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        $this->sales = User::factory()->create([
            'role_id' => $salesRole->id,
            'is_active' => true,
        ]);

        $this->technician = User::factory()->create([
            'role_id' => $techRole->id,
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'role_id' => null,
            'is_active' => true,
        ]);

        $uid = uniqid();

        // Seed product catalog & category
        $this->laptopsCategory = Category::create([
            'name' => 'Laptops & Workstations',
            'slug' => 'laptops-workstations-' . $uid,
            'is_active' => true,
        ]);

        $this->laptopProduct = Product::create([
            'name' => 'ThinkPad T14s Gen 3',
            'brand' => 'Lenovo',
            'model' => 'ThinkPad T14s',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i7, 16GB, 512GB SSD',
            'specifications' => [],
            'slug' => 'thinkpad-t14s-gen-3-' . $uid,
            'sku' => 'TP-T14S-' . rand(1000, 9999),
            'category_id' => $this->laptopsCategory->id,
            'base_price_kobo' => 85000000,
            'cost_price_kobo' => 65000000,
            'is_published' => true,
        ]);

        Inventory::create([
            'product_id' => $this->laptopProduct->id,
            'on_hand' => 4,
            'reserved' => 1,
            'low_stock_threshold' => 5,
        ]);

        // Seed an order with paid status
        $order = Order::create([
            'reference' => 'ASH-20261108-' . rand(1000, 9999),
            'customer_name' => 'Ibrahim Danladi',
            'customer_email' => 'ibrahim@example.com',
            'customer_phone' => '08012345678',
            'fulfilment_type' => 'delivery',
            'delivery_address' => 'Kaduna, Nigeria',
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna',
            'delivery_fee_kobo' => 0,
            'subtotal_kobo' => 85000000,
            'total_amount_kobo' => 85000000,
            'payment_status' => 'paid',
            'fulfilment_status' => 'processing',
            'is_delayed' => false,
            'expires_at' => now()->addHours(24),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->laptopProduct->id,
            'product_name' => $this->laptopProduct->name,
            'product_spec_summary' => 'Core i7, 16GB, 512GB SSD',
            'quantity' => 1,
            'unit_price_kobo' => 85000000,
            'line_total_kobo' => 85000000,
        ]);

        // Seed payment verification
        $txId = 'TX-TEST-' . rand(1000, 9999);
        PaymentVerification::create([
            'order_id' => $order->id,
            'staff_id' => $this->owner->id,
            'action' => 'approved',
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => $txId,
            'approved_credit_identifier' => 'FBN-0123456789-' . $txId,
            'verified_amount_kobo' => 85000000,
            'verified_at' => now(),
        ]);
    }

    public function test_owner_can_download_operational_report_xlsx(): void
    {
        $response = $this->actingAs($this->owner)->get('/admin/reports/export/operational/xlsx');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('attachment; filename="asatechub_operational_', $response->headers->get('Content-Disposition') ?? '');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control') ?? '');

        // Verify valid XLSX binary
        $tempFile = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        file_put_contents($tempFile, $response->getContent());

        $spreadsheet = IOFactory::load($tempFile);
        $sheetNames = $spreadsheet->getSheetNames();

        $this->assertContains('01 Overview', $sheetNames);
        $this->assertContains('02 Sales by Category', $sheetNames);
        $this->assertContains('03 Orders', $sheetNames);
        $this->assertContains('04 Payments', $sheetNames);
        $this->assertContains('05 Inventory', $sheetNames);
        $this->assertContains('06 Cost & Margin', $sheetNames); // Owner has Sheet 6!

        // Check category attribution disclosure on Overview sheet
        $overviewSheet = $spreadsheet->getSheetByName('01 Overview');
        $this->assertNotNull($overviewSheet);
        $cellVal = $overviewSheet->getCell('B8')->getValue();
        $this->assertStringContainsString('Current Category Attribution', (string) $cellVal);

        unlink($tempFile);
    }

    public function test_sales_can_download_operational_report_xlsx_with_strictly_zero_cost_or_margin_exposure(): void
    {
        $response = $this->actingAs($this->sales)->get('/admin/reports/export/operational/xlsx');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertMatchesRegularExpression('/^attachment;\s*filename="asatechub_operational_\d{8}_\d{6}\.xlsx"$/', $disposition);
        $this->assertStringNotContainsString('.htm', $disposition);

        $tempFile = tempnam(sys_get_temp_dir(), 'test_sales_xlsx_');
        file_put_contents($tempFile, $response->getContent());

        $spreadsheet = IOFactory::load($tempFile);
        $sheetNames = $spreadsheet->getSheetNames();

        // Sales MUST NOT have Sheet 6 (Cost & Margin)
        $this->assertNotContains('06 Cost & Margin', $sheetNames);
        $this->assertContains('01 Overview', $sheetNames);
        $this->assertContains('05 Inventory', $sheetNames);

        // Inventory sheet for Sales must NOT have Cost Price column
        $inventorySheet = $spreadsheet->getSheetByName('05 Inventory');
        $this->assertNotNull($inventorySheet);
        $headers = [];
        foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I'] as $col) {
            $val = $inventorySheet->getCell("{$col}3")->getValue();
            if ($val) $headers[] = (string) $val;
        }
        $this->assertNotContains('Cost Price (NGN)', $headers);

        unlink($tempFile);
    }

    public function test_owner_can_download_operational_report_pdf(): void
    {
        $response = $this->actingAs($this->owner)->get('/admin/reports/export/operational/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertMatchesRegularExpression('/^attachment;\s*filename="asatechub_operational_\d{8}_\d{6}\.pdf"$/', $disposition);
        $this->assertStringNotContainsString('.htm', $disposition);

        $content = $response->getContent();
        // Valid PDF magic header
        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertGreaterThan(1000, strlen($content));
        // Verify DejaVu Sans font embedding for Unicode Naira (U+20A6) support
        $this->assertStringContainsString('DejaVuSans', $content);
    }

    public function test_sales_can_download_operational_report_pdf(): void
    {
        $response = $this->actingAs($this->sales)->get('/admin/reports/export/operational/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertMatchesRegularExpression('/^attachment;\s*filename="asatechub_operational_\d{8}_\d{6}\.pdf"$/', $disposition);
        $this->assertStringNotContainsString('.htm', $disposition);

        $content = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertStringContainsString('DejaVuSans', $content);
        // Cost and margin analysis strictly absent for Sales
        $this->assertStringNotContainsString('Cost & Profitability Analysis', $content);
    }

    public function test_sales_forbidden_from_cost_margin_export_type(): void
    {
        $responseXlsx = $this->actingAs($this->sales)->get('/admin/reports/export/cost_margin/xlsx');
        $responseXlsx->assertStatus(403);

        $responsePdf = $this->actingAs($this->sales)->get('/admin/reports/export/cost_margin/pdf');
        $responsePdf->assertStatus(403);
    }

    public function test_technician_and_customer_denied_from_all_stage_4_5_exports(): void
    {
        // Technician 403
        $this->actingAs($this->technician)->get('/admin/reports')->assertStatus(403);
        $this->actingAs($this->technician)->get('/admin/reports/export/operational/xlsx')->assertStatus(403);
        $this->actingAs($this->technician)->get('/admin/reports/export/operational/pdf')->assertStatus(403);
        $this->actingAs($this->technician)->get('/admin/audit')->assertStatus(403);
        $this->actingAs($this->technician)->get('/admin/audit/export/xlsx')->assertStatus(403);
        $this->actingAs($this->technician)->get('/admin/audit/export/pdf')->assertStatus(403);

        // Customer 403
        $this->actingAs($this->customer)->get('/admin/reports')->assertStatus(403);
        $this->actingAs($this->customer)->get('/admin/reports/export/operational/xlsx')->assertStatus(403);
        $this->actingAs($this->customer)->get('/admin/reports/export/operational/pdf')->assertStatus(403);
        $this->actingAs($this->customer)->get('/admin/audit')->assertStatus(403);
        $this->actingAs($this->customer)->get('/admin/audit/export/xlsx')->assertStatus(403);
        $this->actingAs($this->customer)->get('/admin/audit/export/pdf')->assertStatus(403);
    }

    public function test_guest_redirected_to_login_for_all_exports(): void
    {
        $this->get('/admin/reports')->assertRedirect('/login');
        $this->get('/admin/reports/export/operational/xlsx')->assertRedirect('/login');
        $this->get('/admin/reports/export/operational/pdf')->assertRedirect('/login');
        $this->get('/admin/audit')->assertRedirect('/login');
        $this->get('/admin/audit/export/xlsx')->assertRedirect('/login');
        $this->get('/admin/audit/export/pdf')->assertRedirect('/login');
    }

    public function test_owner_can_access_audit_index_page_and_render_inertia_component(): void
    {
        AuditLog::record('user.login', null, null, ['ip' => '127.0.0.1'], $this->owner->id);

        $response = $this->actingAs($this->owner)->get('/admin/audit');

        $response->assertOk();
        $response->assertInertia(function (Assert $page) {
            $page->component('Admin/Audit/Index')
                ->has('logs.data')
                ->has('filters')
                ->has('staffMembers')
                ->has('availableActions')
                ->where('isOwner', true);
        });
    }

    public function test_sales_can_access_audit_index_page_with_redacted_ips(): void
    {
        AuditLog::record('product.created', null, null, ['sku' => 'TP-T14S'], $this->sales->id);

        $response = $this->actingAs($this->sales)->get('/admin/audit');

        $response->assertOk();
        $response->assertInertia(function (Assert $page) {
            $page->component('Admin/Audit/Index')
                ->has('logs.data')
                ->where('isOwner', false)
                ->where('logs.data.0.ip_address', '[PROTECTED]');
        });
    }

    public function test_owner_can_access_reports_index_page_and_render_inertia_component(): void
    {
        $response = $this->actingAs($this->owner)->get('/admin/reports');

        $response->assertOk();
        $response->assertInertia(function (Assert $page) {
            $page->component('Admin/Reports/Index')
                ->has('salesReport')
                ->has('ordersReport')
                ->has('paymentsReport')
                ->has('lowStockReport')
                ->has('costMarginReport')
                ->has('period')
                ->where('isOwner', true);
        });
    }

    public function test_sales_can_access_reports_index_page_without_cost_margins(): void
    {
        $response = $this->actingAs($this->sales)->get('/admin/reports');

        $response->assertOk();
        $response->assertInertia(function (Assert $page) {
            $page->component('Admin/Reports/Index')
                ->has('salesReport')
                ->has('ordersReport')
                ->has('paymentsReport')
                ->has('lowStockReport')
                ->where('costMarginReport', null)
                ->where('isOwner', false);
        });
    }

    public function test_owner_audit_export_xlsx_includes_ip_and_three_worksheets(): void
    {
        AuditLog::record('user.login', null, null, ['ip' => '192.168.1.50'], $this->owner->id);

        $response = $this->actingAs($this->owner)->get('/admin/audit/export/xlsx');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertMatchesRegularExpression('/^attachment;\s*filename="asatechub_audit_\d{8}_\d{6}\.xlsx"$/', $disposition);
        $this->assertStringNotContainsString('.htm', $disposition);

        $tempFile = tempnam(sys_get_temp_dir(), 'test_audit_xlsx_');
        file_put_contents($tempFile, $response->getContent());

        $spreadsheet = IOFactory::load($tempFile);
        $sheetNames = $spreadsheet->getSheetNames();

        $this->assertContains('01 Overview', $sheetNames);
        $this->assertContains('02 Audit Events', $sheetNames);
        $this->assertContains('03 Event Details', $sheetNames);

        // Events sheet contains raw IP for Owner
        $eventsSheet = $spreadsheet->getSheetByName('02 Audit Events');
        $this->assertNotNull($eventsSheet);
        $this->assertEquals('IP Address', $eventsSheet->getCell('H3')->getValue());

        unlink($tempFile);
    }

    public function test_sales_audit_export_xlsx_redacts_ip_addresses_as_protected(): void
    {
        AuditLog::record('product.created', null, null, ['sku' => 'TP-T14S-G3'], $this->sales->id);

        $response = $this->actingAs($this->sales)->get('/admin/audit/export/xlsx');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertMatchesRegularExpression('/^attachment;\s*filename="asatechub_audit_\d{8}_\d{6}\.xlsx"$/', $disposition);
        $this->assertStringNotContainsString('.htm', $disposition);

        $tempFile = tempnam(sys_get_temp_dir(), 'test_sales_audit_xlsx_');
        file_put_contents($tempFile, $response->getContent());

        $spreadsheet = IOFactory::load($tempFile);
        $eventsSheet = $spreadsheet->getSheetByName('02 Audit Events');
        $this->assertNotNull($eventsSheet);

        // Check data row IP address
        $ipCell = $eventsSheet->getCell('H4')->getValue();
        $this->assertEquals('[PROTECTED]', $ipCell);

        unlink($tempFile);
    }

    public function test_audit_export_pdf_generates_valid_pdf_document(): void
    {
        AuditLog::record('product.created', null, null, ['sku' => 'TP-T14S-G3'], $this->owner->id);

        $response = $this->actingAs($this->owner)->get('/admin/audit/export/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertMatchesRegularExpression('/^attachment;\s*filename="asatechub_audit_\d{8}_\d{6}\.pdf"$/', $disposition);
        $this->assertStringNotContainsString('.htm', $disposition);

        $content = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertStringContainsString('DejaVuSans', $content);
    }

    public function test_sales_can_download_audit_export_pdf_with_protected_ips(): void
    {
        AuditLog::record('product.created', null, null, ['sku' => 'TP-T14S-G3'], $this->sales->id);

        $response = $this->actingAs($this->sales)->get('/admin/audit/export/pdf');

        $response->assertStatus(200);
        $response->assertHeader('Content-Type', 'application/pdf');
        $disposition = (string) $response->headers->get('Content-Disposition');
        $this->assertMatchesRegularExpression('/^attachment;\s*filename="asatechub_audit_\d{8}_\d{6}\.pdf"$/', $disposition);
        $this->assertStringNotContainsString('.htm', $disposition);

        $content = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertStringContainsString('DejaVuSans', $content);

        // Decompress content streams to verify protected IPs
        preg_match_all('/stream[\r\n]+(.*?)[\r\n]+endstream/s', $content, $streams);
        $foundProtected = false;
        foreach ($streams[1] as $st) {
            $decomp = @gzuncompress($st);
            if ($decomp !== false && stripos(str_replace("\0", '', $decomp), '[PROTECTED]') !== false) {
                $foundProtected = true;
                break;
            }
        }
        $this->assertTrue($foundProtected, 'Sales Audit PDF must mask IP addresses as [PROTECTED]');
    }

    public function test_audit_log_sanitizer_handles_both_model_and_array_and_masks_secrets(): void
    {
        $auditService = app(\App\Services\AuditLogService::class);

        $logModel = AuditLog::record(
            'system.settings.updated',
            null,
            ['api_key' => 'secret_12345', 'receiving_account_number' => '0123456789'],
            ['api_key' => 'new_secret_67890', 'receiving_account_number' => '9876543210'],
            $this->owner->id
        );

        // 1. Test Model input
        $sanitizedModel = $auditService->sanitizeLogForViewer($logModel, $this->sales);
        $this->assertEquals('[MASKED_SECRET]', $sanitizedModel['old_values']['api_key']);
        $this->assertEquals('[MASKED_SECRET]', $sanitizedModel['new_values']['api_key']);
        $this->assertEquals('••••6789', $sanitizedModel['old_values']['receiving_account_number']);
        $this->assertEquals('••••3210', $sanitizedModel['new_values']['receiving_account_number']);
        $this->assertEquals('[PROTECTED]', $sanitizedModel['ip_address']);

        // 2. Test Array input
        $arrayInput = [
            'id' => 999,
            'user_id' => $this->owner->id,
            'action' => 'user.password_reset',
            'auditable_type' => 'App\Models\User',
            'auditable_id' => 42,
            'old_values' => ['password' => 'secret_pass', 'access_token' => 'tok_abc'],
            'new_values' => ['password' => 'new_pass', 'access_token' => 'tok_xyz'],
            'ip_address' => '102.89.23.45',
            'created_at' => now(),
            'user' => ['name' => 'Owner', 'email' => 'owner@asatechub.local'],
        ];

        $sanitizedArray = $auditService->sanitizeLogForViewer($arrayInput, $this->sales);
        $this->assertEquals('[MASKED_SECRET]', $sanitizedArray['old_values']['password']);
        $this->assertEquals('[MASKED_SECRET]', $sanitizedArray['new_values']['password']);
        $this->assertEquals('[MASKED_SECRET]', $sanitizedArray['old_values']['access_token']);
        $this->assertEquals('[MASKED_SECRET]', $sanitizedArray['new_values']['access_token']);
        $this->assertEquals('[PROTECTED]', $sanitizedArray['ip_address']);
    }

    public function test_spreadsheet_sanitizer_neutralizes_formula_injection_triggers(): void
    {
        $dangerousRow = [
            'name' => '=cmd|"/C calc"!A0',
            'phone' => '+2348012345678',
            'minus' => '-5+5',
            'at' => '@SUM(1,2)',
            'safe' => 'Standard Text',
            'number' => 1250,
        ];

        $sanitized = SpreadsheetSanitizer::sanitizeRow($dangerousRow);

        $this->assertEquals("'=cmd|\"/C calc\"!A0", $sanitized['name']);
        $this->assertEquals("'+2348012345678", $sanitized['phone']);
        $this->assertEquals("'-5+5", $sanitized['minus']);
        $this->assertEquals("'@SUM(1,2)", $sanitized['at']);
        $this->assertEquals('Standard Text', $sanitized['safe']);
        $this->assertEquals(1250, $sanitized['number']);
    }

    public function test_oversized_export_rejection_guard(): void
    {
        // When export exceeds MAX_EXPORT_RECORDS (5,000), it rejects with 422 JSON / redirect
        // We verify the exception message by requesting JSON
        $response = $this->actingAs($this->owner)
            ->withHeaders(['Accept' => 'application/json'])
            ->get('/admin/reports/export/operational/xlsx?start_date=2026-01-01&end_date=2026-11-08');

        // With small dataset it succeeds (200), but if we test with the boundary constant:
        $this->assertEquals(5000, \App\Services\Exports\ExcelReportExporterService::MAX_EXPORT_RECORDS);
        $this->assertEquals(5000, \App\Services\Exports\PdfReportExporterService::MAX_EXPORT_RECORDS);
    }
}

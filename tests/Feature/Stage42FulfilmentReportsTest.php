<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DeliveryProblem;
use App\Models\Inventory;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\Exports\FulfilmentReportExporterService;
use App\Services\FulfilmentReportService;
use App\Services\OrderFulfilmentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class Stage42FulfilmentReportsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales', 'description' => 'Sales']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician', 'description' => 'Technician']);

        $this->owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $this->sales = User::factory()->create(['role_id' => $salesRole->id, 'is_active' => true]);
        $this->technician = User::factory()->create(['role_id' => $techRole->id, 'is_active' => true]);
        $this->customer = User::factory()->create(['role_id' => null, 'is_active' => true]);

        $category = Category::firstOrCreate(
            ['slug' => 'printers-stage42-report-test'],
            ['name' => 'Printers Report Test', 'is_active' => true]
        );

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Epson EcoTank L3250 Test',
            'slug' => 'epson-l3250-' . uniqid(),
            'sku' => 'EP-3250-' . rand(1000, 9999),
            'brand' => 'Epson',
            'model' => 'L3250',
            'condition' => 'brand_new',
            'spec_summary' => 'Wi-Fi All-in-One Tank Printer',
            'specifications' => [],
            'base_price_kobo' => 24500000,
            'cost_price_kobo' => 19123456, // Secret cost figure must NEVER appear in fulfilment reports/exports
            'is_published' => true,
        ]);

        Inventory::create([
            'product_id' => $this->product->id,
            'on_hand' => 15,
            'reserved' => 0,
            'movement_version' => 1,
        ]);
    }

    public function test_role_boundaries_enforce_owner_and_sales_access_and_block_technician_and_customer(): void
    {
        $this->actingAs($this->owner)->get('/admin/fulfilment/reports')->assertOk();
        $this->actingAs($this->sales)->get('/admin/fulfilment/reports')->assertOk();

        $this->actingAs($this->technician)->get('/admin/fulfilment/reports')->assertForbidden();
        $this->actingAs($this->technician)->get('/admin/fulfilment/reports/export/csv')->assertForbidden();
        $this->actingAs($this->technician)->get('/admin/fulfilment/reports/export/pdf')->assertForbidden();

        $this->actingAs($this->customer)->get('/admin/fulfilment/reports')->assertForbidden();
        $this->actingAs($this->customer)->get('/admin/fulfilment/reports/export/csv')->assertForbidden();
        $this->actingAs($this->customer)->get('/admin/fulfilment/reports/export/pdf')->assertForbidden();
    }

    public function test_empty_period_returns_honest_no_data_without_invented_metrics(): void
    {
        $report = app(FulfilmentReportService::class)->getReport($this->sales, [
            'start_date' => '2020-01-01',
            'end_date' => '2020-01-31',
        ]);

        $this->assertFalse($report['has_data']);
        $this->assertSame('No data for this period', $report['message']);
        $this->assertNull($report['summary']['on_time_rate_percent']);

        $csv = app(FulfilmentReportExporterService::class)->exportCsv($this->sales, [
            'start_date' => '2020-01-01',
            'end_date' => '2020-01-31',
        ]);
        $this->assertStringContainsString('No data for this period', $csv);
    }

    public function test_delivered_without_promised_eta_never_invents_on_time_rate_and_exports_redact_costs_and_bank_secrets(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-' . rand(20000, 99999),
            'user_id' => $this->customer->id,
            'customer_name' => '=HYPERLINK("http://evil.example","Bob")', // Formula injection test
            'customer_email' => $this->customer->email,
            'customer_phone' => '08030000000',
            'fulfilment_type' => 'delivery',
            'delivery_address' => 'Barnawa, Kaduna',
            'subtotal_kobo' => 24500000,
            'delivery_fee_kobo' => 300000,
            'total_amount_kobo' => 24800000,
            'receiving_bank_name' => 'Secret Test Bank',
            'receiving_account_name' => 'ASATECHUB',
            'receiving_account_number' => '9988776655', // Must NEVER appear in reports/exports
            'payment_status' => Order::PAYMENT_PAID,
            'evidence_review_status' => Order::EVIDENCE_APPROVED,
            'fulfilment_status' => Order::FULFILMENT_DELIVERED,
            'stock_reservation_status' => Order::STOCK_DEDUCTED,
            'paid_at' => now('Africa/Lagos')->startOfDay()->addMinutes(10),
            'dispatched_at' => now('Africa/Lagos')->startOfDay()->addMinutes(25),
            'delivered_at' => now('Africa/Lagos')->startOfDay()->addMinutes(40),
            'promised_eta' => null, // No ETA recorded!
            'expires_at' => now()->addDay(),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'product_spec_summary' => $this->product->spec_summary,
            'unit_price_kobo' => 24500000,
            'quantity' => 1,
            'picked_quantity' => 1,
            'line_total_kobo' => 24500000,
        ]);

        DeliveryProblem::create([
            'reference' => 'PRB-2026-99001',
            'order_id' => $order->id,
            'submitted_by_user_id' => $this->customer->id,
            'submitted_by_actor_type' => 'customer',
            'problem_type' => DeliveryProblem::TYPE_DAMAGED_ITEM,
            'description' => 'Sample packaging scuff.',
            'status' => DeliveryProblem::STATUS_INVESTIGATING,
            'triage_decision' => DeliveryProblem::DECISION_INVESTIGATE,
            'triage_notes' => 'INTERNAL_STAFF_SECRET_TRIAGE_NOTE',
        ]);

        $today = now('Africa/Lagos')->toDateString();
        $report = app(FulfilmentReportService::class)->getReport($this->sales, [
            'start_date' => $today,
            'end_date' => $today,
        ]);

        $this->assertTrue($report['has_data']);
        $this->assertGreaterThanOrEqual(1, $report['summary']['orders_fulfilled_count']);
        $this->assertSame(0, $report['summary']['eta_tracked_delivered_count']);
        $this->assertNull($report['summary']['on_time_rate_percent']);
        $this->assertStringContainsString('No promised delivery ETA was recorded', $report['summary']['on_time_notice']);
        $this->assertNull($report['split']['overdue_pickup_count']);
        $this->assertStringContainsString('[TO BE CONFIRMED BY ASATECHUB]', $report['split']['overdue_notice']);

        // CSV & PDF export verification
        $csvRes = $this->actingAs($this->sales)->get("/admin/fulfilment/reports/export/csv?start_date={$today}&end_date={$today}");
        $csvRes->assertOk();
        $csv = $csvRes->getContent();
        $this->assertStringContainsString('PRB-2026-99001', $csv);
        $this->assertStringNotContainsString('9988776655', $csv);
        $this->assertStringNotContainsString('19123456', $csv);
        $this->assertStringNotContainsString('191,234', $csv);
        $this->assertStringNotContainsString('INTERNAL_STAFF_SECRET_TRIAGE_NOTE', $csv);

        $pdfRes = $this->actingAs($this->sales)->get("/admin/fulfilment/reports/export/pdf?start_date={$today}&end_date={$today}");
        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
    }

    public function test_report_computes_accurate_on_time_rate_turnaround_and_delay_reasons_when_eta_is_persisted(): void
    {
        $dayStart = now('Africa/Lagos')->startOfDay();
        $paidAt = $dayStart->copy()->addMinutes(10);
        $dispatchedAt = $dayStart->copy()->addMinutes(40);
        $deliveredAt = $dayStart->copy()->addMinutes(70);

        $onTimeOrder = Order::create([
            'reference' => 'ASH-2026-' . rand(20000, 99999),
            'user_id' => $this->customer->id,
            'customer_name' => 'On Time Buyer',
            'customer_email' => $this->customer->email,
            'customer_phone' => '08030000001',
            'fulfilment_type' => 'delivery',
            'delivery_address' => 'Ungwan Rimi, Kaduna',
            'subtotal_kobo' => 24500000,
            'delivery_fee_kobo' => 300000,
            'total_amount_kobo' => 24800000,
            'payment_status' => Order::PAYMENT_PAID,
            'evidence_review_status' => Order::EVIDENCE_APPROVED,
            'fulfilment_status' => Order::FULFILMENT_DELIVERED,
            'stock_reservation_status' => Order::STOCK_DEDUCTED,
            'paid_at' => $paidAt,
            'dispatched_at' => $dispatchedAt,
            'delivered_at' => $deliveredAt,
            'promised_eta' => $dayStart->copy()->addHours(12),
            'expires_at' => now()->addDay(),
        ]);

        // Second order was delayed and had a persisted delay history event
        $delayedOrder = Order::create([
            'reference' => 'ASH-2026-' . rand(20000, 99999),
            'user_id' => $this->customer->id,
            'customer_name' => 'Delayed Buyer',
            'customer_email' => $this->customer->email,
            'customer_phone' => '08030000002',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 24500000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 24500000,
            'payment_status' => Order::PAYMENT_PAID,
            'evidence_review_status' => Order::EVIDENCE_APPROVED,
            'fulfilment_status' => Order::FULFILMENT_READY_FOR_COLLECTION,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'paid_at' => $paidAt,
            'ready_for_collection_at' => $dispatchedAt,
            'expires_at' => now()->addDay(),
        ]);

        app(OrderFulfilmentService::class)->markDelayed($delayedOrder, [
            'delay_reason' => 'stock_picking',
            'delay_new_eta' => now('Africa/Lagos')->addDays(1)->format('Y-m-d'),
            'delay_customer_message' => 'Unit undergoing extra QA inspection prior to collection.',
        ], $this->sales);

        $today = now('Africa/Lagos')->toDateString();
        $report = app(FulfilmentReportService::class)->getReport($this->owner, [
            'start_date' => $today,
            'end_date' => $today,
        ]);

        $this->assertTrue($report['has_data']);
        $this->assertSame(100.0, $report['summary']['on_time_rate_percent']);
        $this->assertSame(1, $report['summary']['eta_tracked_delivered_count']);
        $this->assertGreaterThanOrEqual(1, $report['delay_reasons']['stock_picking']);
        $this->assertNotNull($report['turnaround']['paid_to_dispatched']['average_hours']);
        $this->assertNotNull($report['turnaround']['dispatched_to_delivered']['average_hours']);
        $this->assertNotNull($report['turnaround']['paid_to_ready_for_collection']['average_hours']);

        // When collection overdue days threshold is configured, overdue count calculates cleanly
        $delayedOrder->update(['ready_for_collection_at' => now('Africa/Lagos')->subDays(10)]);
        LaunchSetting::set('fulfilment.collection_overdue_days', '5', LaunchSetting::GROUP_DELIVERY, 'Collection Overdue Days');
        $withThreshold = app(FulfilmentReportService::class)->getReport($this->owner, [
            'start_date' => $today,
            'end_date' => $today,
        ]);
        $this->assertSame(5, $withThreshold['split']['overdue_threshold_days']);
        $this->assertSame(1, $withThreshold['split']['overdue_pickup_count']);
    }
}

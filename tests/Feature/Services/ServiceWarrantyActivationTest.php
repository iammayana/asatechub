<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\ServiceCollectionCode;
use App\Models\ServiceEstimate;
use App\Models\ServiceHandover;
use App\Models\ServiceJob;
use App\Models\ServicePayment;
use App\Models\ServiceReceipt;
use App\Models\ServiceWarranty;
use App\Models\User;
use App\Services\Services\ServiceHandoverService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ServiceWarrantyActivationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $customer;
    protected ServiceHandoverService $handoverService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();

        $this->handoverService = app(ServiceHandoverService::class);
    }

    protected function createHandedOverJob(CarbonImmutable $releasedAt): array
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-' . rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'customer_name' => 'Bala Mohammed',
            'customer_email' => 'bala@example.com',
            'customer_phone' => '08033334444',
            'category' => 'laptop',
            'device_brand' => 'HP',
            'device_model' => 'EliteBook 840 G7',
            'serial_number' => '5CG' . rand(100000, 999999),
            'service_type' => 'repair',
            'reported_fault' => 'Screen replacement',
            'accessories_included' => 'Original charger',
            'status' => ServiceJob::STATUS_AWAITING_COLLECTION,
            'paid_amount_kobo' => 6000000,
            'financial_settlement_status' => ServiceJob::SETTLEMENT_FULLY_PAID,
            'priority' => ServiceJob::PRIORITY_STANDARD,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->sales->id,
            'version' => 1,
            'status' => ServiceEstimate::STATUS_APPROVED,
            'scope_summary' => 'FHD IPS Screen replacement',
            'parts_total_kobo' => 5000000,
            'labor_fee_kobo' => 1000000,
            'total_payable_kobo' => 6000000,
            'approved_at' => $releasedAt->subDays(2),
        ]);

        $payment = ServicePayment::create([
            'service_job_id' => $job->id,
            'staff_id' => $this->sales->id,
            'receiving_bank_name' => 'First Bank',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'TXN-' . rand(100000, 999999),
            'claim_identifier' => hash('sha256', 'WAR-' . uniqid()),
            'amount_verified_kobo' => 6000000,
            'amount_applied_kobo' => 6000000,
            'excess_amount_kobo' => 0,
            'excess_status' => ServicePayment::EXCESS_NONE,
            'staff_attestation' => true,
            'status' => ServicePayment::STATUS_VERIFIED,
            'verified_at' => $releasedAt->subDays(1),
        ]);

        ServiceReceipt::create([
            'service_job_id' => $job->id,
            'service_payment_id' => $payment->id,
            'receipt_number' => 'RCP-2026-' . rand(1000, 9999),
            'issued_by_id' => $this->sales->id,
            'customer_name' => $job->customer_name,
            'customer_phone' => $job->customer_phone,
            'customer_email' => $job->customer_email,
            'services_rendered_snapshot' => ['FHD IPS Screen replacement'],
            'fitted_parts_snapshot' => [['name' => 'HP 14-inch FHD IPS Panel', 'quantity' => 1]],
            'amount_paid_kobo' => 6000000,
            'total_service_amount_kobo' => 6000000,
            'balance_remaining_kobo' => 0,
            'payment_methods_summary' => ['method' => 'bank_transfer'],
            'status' => ServiceReceipt::STATUS_ISSUED,
            'issued_at' => $releasedAt->subDays(1),
        ]);

        $code = app(\App\Services\Services\ServiceCollectionCodeService::class)->generateForJob($job, $this->sales);

        return [$job, $code->decryptCode()];
    }

    public function test_warranty_duration_is_exactly_30_calendar_days_720_hours(): void
    {
        $releasedAt = CarbonImmutable::parse('2026-11-20 14:30:00', 'UTC');

        CarbonImmutable::setTestNow($releasedAt);

        [$job, $plainCode] = $this->createHandedOverJob($releasedAt);

        $this->actingAs($this->sales);

        $response = $this->postJson(route('admin.services.handover.execute', $job->reference), [
            'collection_code' => $plainCode,
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
            'handover_notes' => 'Customer collected laptop personally at main counter.',
        ]);

        $response->assertRedirect(route('admin.services.handover.show', $job->reference));
        $response->assertSessionHas('success');

        $warranty = ServiceWarranty::where('service_job_id', $job->id)->firstOrFail();

        $this->assertEquals($releasedAt->toDateTimeString(), $warranty->starts_at->toDateTimeString());
        $expectedExpiry = $releasedAt->addDays(30);
        $this->assertEquals($expectedExpiry->toDateTimeString(), $warranty->expires_at->toDateTimeString());

        // Check exact 720 hours
        $this->assertEquals(720, $warranty->starts_at->diffInHours($warranty->expires_at));
        $this->assertEquals(30, $warranty->duration_days);

        CarbonImmutable::setTestNow();
    }

    public function test_warranty_active_status_inclusive_start_and_exclusive_expiry(): void
    {
        $releasedAt = CarbonImmutable::parse('2026-06-01 10:00:00', 'UTC');
        CarbonImmutable::setTestNow($releasedAt);

        [$job, $plainCode] = $this->createHandedOverJob($releasedAt);

        $this->actingAs($this->sales)->postJson(route('admin.services.handover.execute', $job->reference), [
            'collection_code' => $plainCode,
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
            'handover_notes' => 'Customer verified device.',
        ]);

        $warranty = ServiceWarranty::where('service_job_id', $job->id)->firstOrFail();

        // 1. Exactly at starts_at -> Active
        CarbonImmutable::setTestNow($releasedAt);
        $this->assertTrue($warranty->isActive());

        // 2. Midway through -> Active
        CarbonImmutable::setTestNow($releasedAt->addDays(15));
        $this->assertTrue($warranty->isActive());

        // 3. One second before expires_at -> Active
        CarbonImmutable::setTestNow($warranty->expires_at->subSeconds(1));
        $this->assertTrue($warranty->isActive());

        // 4. Exactly at expires_at -> INACTIVE (exclusive)
        CarbonImmutable::setTestNow($warranty->expires_at);
        $this->assertFalse($warranty->isActive());

        // 5. Past expires_at -> INACTIVE
        CarbonImmutable::setTestNow($warranty->expires_at->addDays(1));
        $this->assertFalse($warranty->isActive());

        CarbonImmutable::setTestNow();
    }

    public function test_warranty_across_month_boundaries_and_leap_years(): void
    {
        // Leap year: Feb 2028 (2028 is leap year)
        $releasedAt = CarbonImmutable::parse('2028-02-15 12:00:00', 'UTC');
        CarbonImmutable::setTestNow($releasedAt);

        [$job, $plainCode] = $this->createHandedOverJob($releasedAt);

        $this->actingAs($this->sales)->postJson(route('admin.services.handover.execute', $job->reference), [
            'collection_code' => $plainCode,
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
            'handover_notes' => 'Leap year handover.',
        ]);

        $warranty = ServiceWarranty::where('service_job_id', $job->id)->firstOrFail();

        // In 2028, Feb has 29 days.
        // Feb 15 + 14 days = Feb 29. Feb 29 + 16 days = March 16. Total = 30 days.
        $this->assertEquals('2028-03-16 12:00:00', $warranty->expires_at->toDateTimeString());
        $this->assertEquals(720, $warranty->starts_at->diffInHours($warranty->expires_at));

        CarbonImmutable::setTestNow();
    }

    public function test_warranty_certificate_view_and_pdf_download(): void
    {
        $releasedAt = CarbonImmutable::parse('2026-11-20 14:00:00', 'UTC');
        CarbonImmutable::setTestNow($releasedAt);

        [$job, $plainCode] = $this->createHandedOverJob($releasedAt);

        $this->actingAs($this->sales)->postJson(route('admin.services.handover.execute', $job->reference), [
            'collection_code' => $plainCode,
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
            'handover_notes' => 'Customer handover verified.',
        ]);

        $warranty = ServiceWarranty::where('service_job_id', $job->id)->firstOrFail();

        // Test web view for authenticated customer
        $this->actingAs($this->customer);
        $viewResponse = $this->get(route('services.warranty', $job->reference));
        $viewResponse->assertStatus(200);
        $viewResponse->assertInertia(fn ($page) => $page
            ->component('Services/Warranty')
            ->has('warranty')
            ->where('warranty.reference', $warranty->warranty_reference)
        );

        // Test PDF download stream
        $pdfResponse = $this->get(route('services.warranty.pdf', $job->reference));
        $pdfResponse->assertStatus(200);
        $pdfResponse->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('attachment;', $pdfResponse->headers->get('Content-Disposition') ?? '');
        $this->assertStringContainsString('ASATECHUB-Warranty-' . $warranty->warranty_reference . '.pdf', $pdfResponse->headers->get('Content-Disposition') ?? '');
        $this->assertNotEmpty($pdfResponse->getContent());

        CarbonImmutable::setTestNow();
    }

    public function test_completed_job_immutability(): void
    {
        $releasedAt = CarbonImmutable::parse('2026-11-20 14:00:00', 'UTC');
        CarbonImmutable::setTestNow($releasedAt);

        [$job, $plainCode] = $this->createHandedOverJob($releasedAt);

        $this->actingAs($this->sales)->postJson(route('admin.services.handover.execute', $job->reference), [
            'collection_code' => $plainCode,
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
            'handover_notes' => 'Customer handover verified.',
        ]);

        $job->refresh();
        $this->assertEquals(ServiceJob::STATUS_COMPLETED, $job->status);

        // Attempting to execute handover again must fail with 422
        $response = $this->actingAs($this->sales)->postJson(route('admin.services.handover.execute', $job->reference), [
            'collection_code' => $plainCode,
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
        ]);

        $response->assertStatus(422);

        CarbonImmutable::setTestNow();
    }
}

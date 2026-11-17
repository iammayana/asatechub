<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\ServiceCollectionCode;
use App\Models\ServiceEstimate;
use App\Models\ServiceJob;
use App\Models\ServicePayment;
use App\Models\ServiceReceipt;
use App\Models\ServiceWarranty;
use App\Models\User;
use App\Services\Services\ServiceCollectionCodeService;
use App\Services\Services\ServiceHandoverService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class Stage35BrowserResponsiveTest extends TestCase
{
    use DatabaseTransactions;

    protected User $sales;
    protected User $customer;
    protected ServiceCollectionCodeService $codeService;
    protected ServiceHandoverService $handoverService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();

        $this->codeService = app(ServiceCollectionCodeService::class);
        $this->handoverService = app(ServiceHandoverService::class);
    }

    protected function createReadyJob(): array
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-RSP-' . rand(1000, 9999),
            'customer_id' => $this->customer->id,
            'customer_name' => 'Fatima Aliyu',
            'customer_email' => 'fatima@example.com',
            'customer_phone' => '08055556666',
            'category' => 'laptop',
            'device_brand' => 'Apple',
            'device_model' => 'MacBook Pro 13',
            'serial_number' => 'C02' . rand(100000, 999999),
            'service_type' => 'repair',
            'reported_fault' => 'Trackpad replacement',
            'accessories_included' => 'Original MagSafe charger',
            'status' => ServiceJob::STATUS_AWAITING_COLLECTION,
            'paid_amount_kobo' => 8500000,
            'financial_settlement_status' => ServiceJob::SETTLEMENT_FULLY_PAID,
            'priority' => ServiceJob::PRIORITY_URGENT,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->sales->id,
            'version' => 1,
            'status' => ServiceEstimate::STATUS_APPROVED,
            'scope_summary' => 'Force Touch Trackpad replacement',
            'parts_total_kobo' => 6500000,
            'labor_fee_kobo' => 2000000,
            'total_payable_kobo' => 8500000,
            'approved_at' => now(),
        ]);

        $payment = ServicePayment::create([
            'service_job_id' => $job->id,
            'staff_id' => $this->sales->id,
            'receiving_bank_name' => 'First Bank',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'TXN-RSP-' . rand(100000, 999999),
            'claim_identifier' => hash('sha256', 'RSP-' . uniqid()),
            'amount_verified_kobo' => 8500000,
            'amount_applied_kobo' => 8500000,
            'excess_amount_kobo' => 0,
            'excess_status' => ServicePayment::EXCESS_NONE,
            'staff_attestation' => true,
            'status' => ServicePayment::STATUS_VERIFIED,
            'verified_at' => now(),
        ]);

        ServiceReceipt::create([
            'service_job_id' => $job->id,
            'service_payment_id' => $payment->id,
            'receipt_number' => 'RCP-2026-RSP-' . rand(1000, 9999),
            'issued_by_id' => $this->sales->id,
            'customer_name' => $job->customer_name,
            'customer_phone' => $job->customer_phone,
            'customer_email' => $job->customer_email,
            'amount_paid_kobo' => 8500000,
            'total_service_amount_kobo' => 8500000,
            'balance_remaining_kobo' => 0,
            'fitted_parts_snapshot' => [],
            'services_rendered_snapshot' => [],
            'payment_methods_summary' => ['method' => 'bank_transfer'],
            'status' => ServiceReceipt::STATUS_ISSUED,
            'issued_at' => now(),
        ]);

        $code = $this->codeService->generateForJob($job, $this->sales);

        return [$job, $code];
    }

    public function test_css_modular_architecture_and_brand_token_compliance(): void
    {
        $appCssPath = resource_path('css/app.css');
        $handoverCssPath = resource_path('css/components/service_handover.css');

        $this->assertFileExists($appCssPath);
        $this->assertFileExists($handoverCssPath);

        $appCss = file_get_contents($appCssPath);
        $this->assertStringContainsString('@import "./components/service_handover.css";', $appCss);

        $handoverCss = file_get_contents($handoverCssPath);

        // Verify approved color tokens usage
        $this->assertStringContainsString('var(--color-navy)', $handoverCss);
        $this->assertStringContainsString('var(--color-blue)', $handoverCss);
        $this->assertStringContainsString('var(--color-cyan)', $handoverCss);
        $this->assertStringContainsString('var(--color-surface)', $handoverCss);
        $this->assertStringContainsString('var(--color-border)', $handoverCss);
        $this->assertStringContainsString('var(--touch-target-min)', $handoverCss);

        // Verify focus-visible and reduced motion standards
        $this->assertStringContainsString(':focus-visible', $handoverCss);
        $this->assertStringContainsString('prefers-reduced-motion', $handoverCss);

        // Verify no unauthorized frameworks
        $this->assertStringNotContainsString('@tailwind', $handoverCss);
        $this->assertStringNotContainsString('bootstrap', strtolower($handoverCss));
    }

    public function test_handover_counter_screen_component_and_props(): void
    {
        [$job, $code] = $this->createReadyJob();

        $response = $this->actingAs($this->sales)
            ->get(route('admin.services.handover.show', $job->reference));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Services/Handover')
            ->has('job')
            ->has('allowedIdTypes')
            ->has('isOwner')
            ->where('job.reference', $job->reference)
            ->where('job.is_fully_paid', true)
            ->where('job.active_code_exists', true)
        );
    }

    public function test_customer_warranty_certificate_screen_component_and_props(): void
    {
        [$job, $code] = $this->createReadyJob();
        $plainCode = $code->decryptCode();

        // Execute handover
        $handover = $this->handoverService->executeHandover($job->id, [
            'collection_code' => $plainCode,
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
        ], $this->sales);

        $response = $this->actingAs($this->customer)
            ->get(route('services.warranty', $job->reference));

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/Warranty')
            ->has('job')
            ->has('warranty')
            ->has('handover')
            ->where('job.reference', $job->reference)
            ->where('warranty.duration_days', 30)
            ->where('warranty.is_active', true)
        );
    }

    public function test_tracking_screen_reflects_collection_code_and_warranty_status(): void
    {
        [$job, $code] = $this->createReadyJob();
        $plainCode = $code->decryptCode();

        // 1. Awaiting collection: owner sees collection code
        $trackResponse = $this->actingAs($this->customer)
            ->get(route('services.show', $job->reference));

        $trackResponse->assertStatus(200);
        $trackResponse->assertInertia(fn ($page) => $page
            ->component('Services/Track')
            ->where('verifiedJob.collection_code', $plainCode)
            ->where('verifiedJob.is_fully_paid', true)
        );

        // 2. Handover completed: tracking links to warranty certificate
        $this->handoverService->executeHandover($job->id, [
            'collection_code' => $plainCode,
            'collector_type' => 'customer',
            'collector_name' => $job->customer_name,
            'collector_phone' => $job->customer_phone,
            'condition_verified' => true,
            'accessories_reconciled' => true,
            'power_on_tested' => true,
            'customer_acknowledged' => true,
        ], $this->sales);

        $completedTrackResponse = $this->actingAs($this->customer)
            ->get(route('services.show', $job->reference));

        $completedTrackResponse->assertStatus(200);
        $completedTrackResponse->assertInertia(fn ($page) => $page
            ->component('Services/Track')
            ->where('verifiedJob.status', ServiceJob::STATUS_COMPLETED)
            ->has('verifiedJob.warranty_url')
        );
    }
}

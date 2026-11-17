<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\LaunchSetting;
use App\Models\ServiceEstimate;
use App\Models\ServiceJob;
use App\Models\ServiceJobPart;
use App\Models\User;
use App\Services\Services\ServicePaymentVerificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class Stage34BrowserResponsiveTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $customer;
    protected ServicePaymentVerificationService $verificationService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();
        $this->verificationService = app(ServicePaymentVerificationService::class);

        LaunchSetting::set('bank_name', 'First Bank of Nigeria', 'bank', 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', 'bank', 'Account Name');
        LaunchSetting::set('account_number', '0123456789', 'bank', 'Account Number');
    }

    public function test_customer_payment_screen_renders_with_expected_inertia_props(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-4001',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Browser Customer',
            'customer_email' => 'browser@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'XPS 13',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Screen flicker',
            'status' => ServiceJob::STATUS_READY,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => 3000000,
            'parts_subtotal_kobo' => 7000000,
            'total_payable_kobo' => 10000000,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        $response = $this->actingAs($this->customer)
            ->get("/services/{$job->reference}/pay");

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/Pay')
            ->has('job')
            ->where('job.reference', 'SRV-2026-4001')
            ->where('job.payable_total_kobo', 10000000)
            ->where('job.outstanding_balance_kobo', 10000000)
            ->has('bankDetails')
            ->where('bankDetails.bank_name', 'First Bank of Nigeria')
        );
    }

    public function test_admin_verification_queue_renders_with_pending_evidence(): void
    {
        $response = $this->actingAs($this->sales)
            ->get('/admin/services/payments?tab=queue');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Services/Payments/VerificationQueue')
            ->has('pendingEvidence')
            ->has('configuredBank')
            ->where('currentTab', 'queue')
        );
    }

    public function test_admin_payment_ledger_renders_with_verified_records(): void
    {
        $response = $this->actingAs($this->owner)
            ->get('/admin/services/payments?tab=ledger');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Services/Payments/Ledger')
            ->has('payments')
            ->where('currentTab', 'ledger')
        );
    }

    public function test_admin_excess_queue_renders_with_excess_filter(): void
    {
        $response = $this->actingAs($this->owner)
            ->get('/admin/services/payments?tab=excess');

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Admin/Services/Payments/Ledger')
            ->has('payments')
            ->where('currentTab', 'excess')
        );
    }

    public function test_official_receipt_renders_with_fitted_parts_and_customer_data(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-4002',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Receipt Browser Customer',
            'customer_email' => 'rcpbrowser@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'Precision',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'GPU fan',
            'status' => ServiceJob::STATUS_READY,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => 2000000,
            'parts_subtotal_kobo' => 1500000,
            'total_payable_kobo' => 3500000,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        ServiceJobPart::create([
            'service_job_id' => $job->id,
            'requested_by_id' => $this->owner->id,
            'part_name' => 'Dell Precision Left Cooling Fan',
            'spec_compatibility' => 'FAN-DELL-P01',
            'quantity_needed' => 1,
            'quantity_fitted' => 1,
            'status' => ServiceJobPart::STATUS_FITTED,
        ]);

        $this->verificationService->verifyPayment($job->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'TXN-VIEW-RCP-01',
            'verified_amount_kobo' => 3500000,
        ], $this->owner);

        $response = $this->actingAs($this->customer)
            ->get("/services/{$job->reference}/receipt");

        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Services/Receipt')
            ->has('receipt')
            ->where('receipt.amount_paid_kobo', 3500000)
            ->where('receipt.total_service_amount_kobo', 3500000)
            ->has('receipt.fitted_parts_snapshot')
        );
    }
}

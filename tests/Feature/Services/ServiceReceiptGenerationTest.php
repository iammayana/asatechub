<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\LaunchSetting;
use App\Models\ServiceEstimate;
use App\Models\ServiceJob;
use App\Models\ServiceJobPart;
use App\Models\ServiceReceipt;
use App\Models\User;
use App\Services\Services\ServicePaymentVerificationService;
use App\Support\ReferenceGenerator;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class ServiceReceiptGenerationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $customer;
    protected ServicePaymentVerificationService $verificationService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();
        $this->verificationService = app(ServicePaymentVerificationService::class);

        LaunchSetting::set('bank_name', 'First Bank of Nigeria', 'bank', 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', 'bank', 'Account Name');
        LaunchSetting::set('account_number', '0123456789', 'bank', 'Account Number');
    }

    public function test_receipt_is_allocated_with_rcp_namespace_and_immutable_snapshots(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-5001',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Receipt Customer',
            'customer_email' => 'rcp@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'Latitude 7490',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Screen cracked',
            'status' => ServiceJob::STATUS_READY,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => 2000000,
            'parts_subtotal_kobo' => 3000000,
            'total_payable_kobo' => 5000000,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        // Stage 3.3 fitted part
        ServiceJobPart::create([
            'service_job_id' => $job->id,
            'requested_by_id' => $this->owner->id,
            'part_name' => 'Dell 14-inch Matte LCD Panel',
            'spec_compatibility' => 'LCD-DELL-14M',
            'quantity_needed' => 1,
            'quantity_fitted' => 1,
            'status' => ServiceJobPart::STATUS_FITTED,
        ]);

        // Verify payment in full
        $this->verificationService->verifyPayment($job->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'TXN-RCP-001',
            'verified_amount_kobo' => 5000000,
        ], $this->owner);

        $job->refresh();

        $receipt = $job->latestReceipt;
        $this->assertNotNull($receipt);

        // Verify RCP-YYYY-XXXX namespace
        $this->assertTrue(ReferenceGenerator::validate($receipt->receipt_number, ReferenceGenerator::PREFIX_RECEIPT));
        $this->assertSame(ServiceReceipt::STATUS_ISSUED, $receipt->status);
        $this->assertSame(5000000, $receipt->amount_paid_kobo);
        $this->assertSame(5000000, $receipt->total_service_amount_kobo);
        $this->assertSame(0, $receipt->balance_remaining_kobo);

        // Verify fitted parts snapshot contains stage 3.3 part data
        $this->assertNotEmpty($receipt->fitted_parts_snapshot);
        $this->assertSame('Dell 14-inch Matte LCD Panel', $receipt->fitted_parts_snapshot[0]['part_name']);
        $this->assertSame(1, $receipt->fitted_parts_snapshot[0]['quantity']);
        $this->assertSame('fitted', $receipt->fitted_parts_snapshot[0]['status']);

        // Verify bank details snapshot
        $this->assertSame('TXN-RCP-001', $receipt->payment_methods_summary['bank_transaction_id']);
        $this->assertSame('First Bank of Nigeria', $receipt->payment_methods_summary['receiving_bank']);
    }

    public function test_voiding_receipt_records_audit_reason(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-5002',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Void Customer',
            'customer_email' => 'void@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'HP',
            'device_model' => 'Envy 13',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Battery replacement',
            'status' => ServiceJob::STATUS_READY,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => 1500000,
            'parts_subtotal_kobo' => 0,
            'total_payable_kobo' => 1500000,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        $this->verificationService->verifyPayment($job->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'TXN-VOID-002',
            'verified_amount_kobo' => 1500000,
        ], $this->owner);

        $job->refresh();
        $receipt = $job->latestReceipt;
        $this->assertNotNull($receipt);

        $receipt->void($this->owner, 'Customer dispute resolution');

        $receipt->refresh();
        $this->assertSame(ServiceReceipt::STATUS_VOIDED, $receipt->status);
        $this->assertSame('Customer dispute resolution', $receipt->void_reason);
        $this->assertSame($this->owner->id, $receipt->voided_by_id);
    }

    public function test_customer_cannot_view_receipt_for_unsettled_job(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-5003',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Unsettled Customer',
            'customer_email' => 'unsettled@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Asus',
            'device_model' => 'VivoBook',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Charging',
            'status' => ServiceJob::STATUS_READY,
        ]);

        $response = $this->actingAs($this->customer)->get("/services/{$job->reference}/receipt");
        $response->assertStatus(404);
    }
}

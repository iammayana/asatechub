<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\BankTransactionClaim;
use App\Models\LaunchSetting;
use App\Models\ServiceEstimate;
use App\Models\ServiceJob;
use App\Models\ServiceJobPart;
use App\Models\ServicePayment;
use App\Models\ServicePaymentEvidence;
use App\Models\ServiceReceipt;
use App\Models\User;
use App\Services\Services\ServicePaymentEvidenceService;
use App\Services\Services\ServicePaymentVerificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ServicePaymentVerificationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $customer;
    protected ServicePaymentVerificationService $verificationService;
    protected ServicePaymentEvidenceService $evidenceService;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();

        $this->verificationService = app(ServicePaymentVerificationService::class);
        $this->evidenceService = app(ServicePaymentEvidenceService::class);

        LaunchSetting::set('bank_name', 'First Bank of Nigeria', 'bank', 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', 'bank', 'Account Name');
        LaunchSetting::set('account_number', '0123456789', 'bank', 'Account Number');
    }

    public function test_cumulative_partial_payments_advance_settlement_and_issue_receipt_only_on_full_completion(): void
    {
        // 1. Setup Job with ₦60,000 accepted estimate
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-7001',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Partial Customer',
            'customer_email' => 'partial@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'Latitude 5420',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Screen replacement',
            'status' => ServiceJob::STATUS_READY,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => 2000000,
            'parts_subtotal_kobo' => 4000000,
            'total_payable_kobo' => 6000000,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        // Stage 3.3 Fitted Part snapshot
        ServiceJobPart::create([
            'service_job_id' => $job->id,
            'requested_by_id' => $this->owner->id,
            'part_name' => 'FHD 14.0 LED Screen',
            'spec_compatibility' => 'SCR-DELL-14',
            'quantity_needed' => 1,
            'quantity_fitted' => 1,
            'status' => ServiceJobPart::STATUS_FITTED,
        ]);

        // Customer uploads 1st evidence of ₦40,000
        $file1 = UploadedFile::fake()->create('partial_1.jpg', 400, 'image/jpeg');
        $evidence1 = $this->evidenceService->submitEvidence($job, $file1, [
            'amount_declared_kobo' => 4000000,
            'transfer_reference' => 'TXN-PARTIAL-01',
        ], $this->customer);

        // Staff verifies 1st deposit of ₦40,000
        $this->verificationService->verifyPayment($job->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'BANK-PARTIAL-001',
            'verified_amount_kobo' => 4000000,
            'payment_evidence_id' => $evidence1->id,
        ], $this->sales);

        $job->refresh();

        // INVARIANT CHECKS FOR PARTIAL PAYMENT
        $this->assertSame(4000000, $job->paid_amount_kobo);
        $this->assertSame(2000000, $job->outstandingBalanceKobo());
        $this->assertSame(ServiceJob::SETTLEMENT_PARTIALLY_PAID, $job->financial_settlement_status);
        $this->assertSame(ServiceJob::STATUS_READY, $job->status); // Remains in 'ready'
        $this->assertFalse($job->isFullyPaid());
        $this->assertNull($job->latestReceipt); // NO receipt issued

        // Customer uploads 2nd evidence of remaining ₦20,000
        $file2 = UploadedFile::fake()->create('partial_2.jpg', 400, 'image/jpeg');
        $evidence2 = $this->evidenceService->submitEvidence($job, $file2, [
            'amount_declared_kobo' => 2000000,
            'transfer_reference' => 'TXN-PARTIAL-02',
        ], $this->customer);

        // Staff verifies 2nd deposit of ₦20,000
        $this->verificationService->verifyPayment($job->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'BANK-PARTIAL-002',
            'verified_amount_kobo' => 2000000,
            'payment_evidence_id' => $evidence2->id,
        ], $this->sales);

        $job->refresh();

        // INVARIANT CHECKS FOR FULL COMPLETION
        $this->assertSame(6000000, $job->paid_amount_kobo);
        $this->assertSame(0, $job->outstandingBalanceKobo());
        $this->assertSame(ServiceJob::SETTLEMENT_FULLY_PAID, $job->financial_settlement_status);
        $this->assertSame(ServiceJob::STATUS_AWAITING_COLLECTION, $job->status); // Transitions to awaiting_collection
        $this->assertTrue($job->isFullyPaid());

        // Receipt issued atomically with RCP-YYYY-XXXX namespace
        $receipt = $job->latestReceipt;
        $this->assertNotNull($receipt);
        $this->assertMatchesRegularExpression('/^RCP-\d{4}-\d{4,}$/', $receipt->receipt_number);
        $this->assertSame(6000000, $receipt->amount_paid_kobo);
        $this->assertSame(6000000, $receipt->total_service_amount_kobo);
        $this->assertSame(0, $receipt->balance_remaining_kobo);

        // Check fitted parts snapshot in receipt
        $this->assertCount(1, $receipt->fitted_parts_snapshot);
        $this->assertSame('FHD 14.0 LED Screen', $receipt->fitted_parts_snapshot[0]['part_name']);
    }

    public function test_excess_deposit_applies_repair_liability_and_records_refundable_obligation(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-7002',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Excess Customer',
            'customer_email' => 'excess@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'HP',
            'device_model' => 'ProBook',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'SSD Upgrade',
            'status' => ServiceJob::STATUS_READY,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => 2500000,
            'parts_subtotal_kobo' => 3500000,
            'total_payable_kobo' => 6000000,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        // Customer transfers ₦65,000 on a ₦60,000 repair (₦5,000 excess)
        $this->verificationService->verifyPayment($job->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'BANK-EXCESS-65K',
            'verified_amount_kobo' => 6500000,
        ], $this->owner);

        $job->refresh();

        // INVARIANT CHECKS FOR EXCESS PAYMENT
        $this->assertSame(6000000, $job->paid_amount_kobo); // Only ₦60,000 applied to repair
        $this->assertSame(0, $job->outstandingBalanceKobo());
        $this->assertSame(500000, $job->totalExcessLiabilityKobo()); // ₦5,000 excess liability recorded
        $this->assertSame(ServiceJob::SETTLEMENT_FULLY_PAID_WITH_EXCESS, $job->financial_settlement_status);
        $this->assertSame(ServiceJob::STATUS_AWAITING_COLLECTION, $job->status);

        $payment = $job->payments()->firstOrFail();
        $this->assertSame(6500000, $payment->amount_verified_kobo);
        $this->assertSame(6000000, $payment->amount_applied_kobo);
        $this->assertSame(500000, $payment->excess_amount_kobo);
        $this->assertMatchesRegularExpression('/^EXC-\d{4}-\d{4,}$/', $payment->excess_reference);
        $this->assertSame(ServicePayment::EXCESS_PENDING_OWNER_REVIEW, $payment->excess_status);

        // Receipt issued notes credit held
        $receipt = $job->latestReceipt;
        $this->assertNotNull($receipt);
        $this->assertStringContainsString('excess deposit of ₦5,000.00', $receipt->excess_credit_note);

        // Owner executes external refund of ₦5,000 to customer
        $this->verificationService->recordExternalRefund($payment->id, [
            'refund_tx_id' => 'EXT-REFUND-0099',
            'refund_notes' => 'Transferred ₦5,000 back to customer GTBank account',
        ], $this->owner);

        $payment->refresh();
        $this->assertSame(ServicePayment::EXCESS_REFUND_COMPLETED, $payment->excess_status);
        $this->assertSame('EXT-REFUND-0099', $payment->refund_tx_id);
        $this->assertNotNull($payment->refund_completed_at);
    }

    public function test_missing_staff_attestation_blocks_verification(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-7003',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Attest Customer',
            'customer_email' => 'attest@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'OptiPlex',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'PSU',
            'status' => ServiceJob::STATUS_READY,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => 1000000,
            'parts_subtotal_kobo' => 0,
            'total_payable_kobo' => 1000000,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Staff must explicitly attest');

        $this->verificationService->verifyPayment($job->id, [
            'staff_attestation' => false,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'TXN-NO-ATTEST',
            'verified_amount_kobo' => 1000000,
        ], $this->sales);
    }

    public function test_rejecting_evidence_leaves_job_and_funds_uncompromised(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-7004',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Reject Customer',
            'customer_email' => 'reject@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Lenovo',
            'device_model' => 'T480',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Touchpad',
            'status' => ServiceJob::STATUS_READY,
        ]);

        $file = UploadedFile::fake()->create('blurry.jpg', 300, 'image/jpeg');
        $evidence = $this->evidenceService->submitEvidence($job, $file, [
            'amount_declared_kobo' => 2000000,
        ], $this->customer);

        $this->verificationService->rejectEvidence($job->id, $evidence->id, [
            'rejection_reason' => 'receipt_unclear',
            'staff_rejection_note' => 'Screenshot is unreadable, please re-upload clear statement',
        ], $this->sales);

        $job->refresh();
        $evidence->refresh();

        $this->assertSame(ServiceJob::STATUS_READY, $job->status);
        $this->assertSame(ServiceJob::EVIDENCE_REJECTED, $job->evidence_review_status);
        $this->assertSame(ServicePaymentEvidence::STATUS_REJECTED, $evidence->review_status);
        $this->assertSame('receipt_unclear', $evidence->rejection_reason);
        $this->assertSame(0, $job->paid_amount_kobo);
    }

    public function test_owner_reverses_verified_payment_voids_receipt_resets_settlement_and_blocks_collection(): void
    {
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-7005',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Reverse Customer',
            'customer_email' => 'reverse@example.com',
            'customer_phone' => '08011223344',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Asus',
            'device_model' => 'ZenBook',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Motherboard repair',
            'status' => ServiceJob::STATUS_READY,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => 5000000,
            'parts_subtotal_kobo' => 0,
            'total_payable_kobo' => 5000000,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        // Verify full payment
        $this->verificationService->verifyPayment($job->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'BANK-FRAUD-REV',
            'verified_amount_kobo' => 5000000,
        ], $this->owner);

        $job->refresh();
        $this->assertSame(ServiceJob::STATUS_AWAITING_COLLECTION, $job->status);
        $this->assertSame(ServiceJob::SETTLEMENT_FULLY_PAID, $job->financial_settlement_status);

        $payment = $job->payments()->firstOrFail();
        $receipt = $job->latestReceipt;
        $this->assertNotNull($receipt);

        // Owner executes reversal
        $this->verificationService->reversePayment($payment->id, 'Bank recalled transfer due to fraud report', $this->owner);

        $job->refresh();
        $payment->refresh();
        $receipt->refresh();

        // INVARIANTS AFTER REVERSAL
        $this->assertSame(ServicePayment::STATUS_REVERSED, $payment->status);
        $this->assertSame(ServiceJob::STATUS_READY, $job->status); // Reverts back to ready, blocking collection!
        $this->assertSame(ServiceJob::SETTLEMENT_UNPAID, $job->financial_settlement_status);
        $this->assertSame(0, $job->paid_amount_kobo);
        $this->assertSame(ServiceReceipt::STATUS_VOIDED, $receipt->status); // Receipt is voided
        $this->assertSame('Payment reversal: Bank recalled transfer due to fraud report', $receipt->void_reason);

        // Bank claim remains permanently locked in database
        $claim = BankTransactionClaim::where('bank_transaction_id', 'BANK-FRAUD-REV')->firstOrFail();
        $this->assertSame(BankTransactionClaim::STATUS_REVERSED, $claim->status);
    }
}

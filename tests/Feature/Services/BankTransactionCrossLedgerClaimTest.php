<?php

declare(strict_types=1);

namespace Tests\Feature\Services;

use App\Models\BankTransactionClaim;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\PaymentEvidence;
use App\Models\Product;
use App\Models\Role;
use App\Models\ServiceEstimate;
use App\Models\ServiceJob;
use App\Models\User;
use App\Services\PaymentVerificationService;
use App\Services\Services\ServicePaymentVerificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BankTransactionCrossLedgerClaimTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $customer;
    protected ServicePaymentVerificationService $serviceVerificationService;
    protected PaymentVerificationService $retailVerificationService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();

        $this->serviceVerificationService = app(ServicePaymentVerificationService::class);
        $this->retailVerificationService = app(PaymentVerificationService::class);

        LaunchSetting::set('bank_name', 'First Bank of Nigeria', 'bank', 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', 'bank', 'Account Name');
        LaunchSetting::set('account_number', '0123456789', 'bank', 'Account Number');
    }

    public function test_claiming_bank_transaction_credited_to_order_blocks_service_job_claim(): void
    {
        // 1. Setup Retail Order
        $category = Category::where('slug', 'laptops')->firstOrFail();
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Claim Laptop',
            'slug' => 'claim-laptop-' . uniqid(),
            'brand' => 'Dell',
            'spec_summary' => '16GB RAM',
            'specifications' => [],
            'base_price_kobo' => 6000000,
            'is_published' => true,
        ]);
        Inventory::create(['product_id' => $product->id, 'on_hand' => 5, 'reserved' => 1]);

        $order = Order::create([
            'reference' => 'ASH-2026-9001',
            'customer_name' => 'Retail Customer',
            'customer_email' => 'retail@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 6000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 6000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        PaymentEvidence::create([
            'order_id' => $order->id,
            'transfer_reference' => 'TXN-RETAIL-01',
            'amount_declared_kobo' => 6000000,
            'is_latest' => true,
        ]);

        // Retail verification succeeds and claims the transaction ID
        $this->retailVerificationService->verifyPayment($order->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'SHARED-BANK-TX-100',
            'verified_amount_kobo' => 6000000,
        ], $this->owner);

        // Verify claim exists in shared registry
        $canonicalId = BankTransactionClaim::buildClaimIdentifier('First Bank of Nigeria', '0123456789', 'SHARED-BANK-TX-100');
        $this->assertDatabaseHas('bank_transaction_claims', [
            'claim_identifier' => $canonicalId,
            'claimable_type' => 'order',
            'claimable_id' => $order->id,
            'status' => 'active',
        ]);

        // 2. Setup Service Job
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-9001',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Service Customer',
            'customer_email' => 'service@example.com',
            'customer_phone' => '08099887766',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'HP',
            'device_model' => 'EliteBook',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Screen damaged',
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

        // 3. Attempting to claim the same transaction ID for the service job must throw ValidationException
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('has already been credited');

        $this->serviceVerificationService->verifyPayment($job->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'SHARED-BANK-TX-100',
            'verified_amount_kobo' => 6000000,
        ], $this->owner);
    }

    public function test_claiming_bank_transaction_credited_to_service_job_blocks_order_claim(): void
    {
        // 1. Setup Service Job & Verify
        $job = ServiceJob::create([
            'reference' => 'SRV-2026-9002',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Job Customer',
            'customer_email' => 'jobc@example.com',
            'customer_phone' => '08099887766',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'Latitude',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Battery replacement',
            'status' => ServiceJob::STATUS_READY,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => 1000000,
            'parts_subtotal_kobo' => 2000000,
            'total_payable_kobo' => 3000000,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        $this->serviceVerificationService->verifyPayment($job->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'SHARED-BANK-TX-200',
            'verified_amount_kobo' => 3000000,
        ], $this->owner);

        // 2. Setup Retail Order
        $category = Category::where('slug', 'laptops')->firstOrFail();
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Block Laptop',
            'slug' => 'block-laptop-' . uniqid(),
            'brand' => 'Dell',
            'spec_summary' => '8GB RAM',
            'specifications' => [],
            'base_price_kobo' => 3000000,
            'is_published' => true,
        ]);
        Inventory::create(['product_id' => $product->id, 'on_hand' => 5, 'reserved' => 1]);

        $order = Order::create([
            'reference' => 'ASH-2026-9002',
            'customer_name' => 'Blocked Order',
            'customer_email' => 'blocked@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 3000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 3000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        PaymentEvidence::create([
            'order_id' => $order->id,
            'transfer_reference' => 'TXN-BLOCKED-01',
            'amount_declared_kobo' => 3000000,
            'is_latest' => true,
        ]);

        // 3. Attempting to verify retail order with same transaction ID must fail
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('has already been credited');

        $this->retailVerificationService->verifyPayment($order->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'SHARED-BANK-TX-200',
            'verified_amount_kobo' => 3000000,
        ], $this->owner);
    }

    public function test_normalized_bank_transaction_id_matching_ignores_case_and_whitespace(): void
    {
        $id1 = BankTransactionClaim::buildClaimIdentifier('First Bank of Nigeria', '012-345-6789', 'ft-nip 9988');
        $id2 = BankTransactionClaim::buildClaimIdentifier('  first bank OF nigeria  ', '0123456789', 'FT-NIP9988');

        $this->assertSame($id1, $id2);
        $this->assertSame('first bank of nigeria:0123456789:FT-NIP9988', $id1);
    }

    public function test_reversal_does_not_free_claim_for_reuse(): void
    {
        // 1. Create and verify a service payment
        $job1 = ServiceJob::create([
            'reference' => 'SRV-2026-9003',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Job 1',
            'customer_email' => 'j1@example.com',
            'customer_phone' => '08099887766',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'XPS',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Keyboard fault',
            'status' => ServiceJob::STATUS_READY,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job1->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => 1000000,
            'parts_subtotal_kobo' => 1000000,
            'total_payable_kobo' => 2000000,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        $this->serviceVerificationService->verifyPayment($job1->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'PERM-TX-300',
            'verified_amount_kobo' => 2000000,
        ], $this->owner);

        $payment = $job1->payments()->firstOrFail();

        // 2. Owner reverses the payment
        $this->serviceVerificationService->reversePayment($payment->id, 'Clawback reported by bank', $this->owner);

        // Confirm claim status is 'reversed' and row is NOT deleted
        $claim = BankTransactionClaim::where('bank_transaction_id', 'PERM-TX-300')->firstOrFail();
        $this->assertSame(BankTransactionClaim::STATUS_REVERSED, $claim->status);
        $this->assertSame('Clawback reported by bank', $claim->reversal_reason);

        // 3. Second job attempting to claim PERM-TX-300 must STILL BE BLOCKED
        $job2 = ServiceJob::create([
            'reference' => 'SRV-2026-9004',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Job 2',
            'customer_email' => 'j2@example.com',
            'customer_phone' => '08099887766',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'Vostro',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Fan issue',
            'status' => ServiceJob::STATUS_READY,
        ]);

        ServiceEstimate::create([
            'service_job_id' => $job2->id,
            'created_by_id' => $this->owner->id,
            'version' => 1,
            'estimate_type' => ServiceEstimate::TYPE_INITIAL,
            'labour_subtotal_kobo' => 2000000,
            'parts_subtotal_kobo' => 0,
            'total_payable_kobo' => 2000000,
            'status' => ServiceEstimate::STATUS_APPROVED,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('has already been credited');

        $this->serviceVerificationService->verifyPayment($job2->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'PERM-TX-300',
            'verified_amount_kobo' => 2000000,
        ], $this->owner);
    }

    public function test_reassign_claim_preserves_immutable_history(): void
    {
        $claim = BankTransactionClaim::create([
            'claim_identifier' => 'first bank of nigeria:0123456789:REASSIGN-400',
            'claimable_type' => 'service_job',
            'claimable_id' => 10,
            'reference' => 'SRV-2026-0010',
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'REASSIGN-400',
            'verified_amount_kobo' => 5000000,
            'claimed_by_id' => $this->owner->id,
            'claimed_at' => now(),
            'status' => BankTransactionClaim::STATUS_ACTIVE,
        ]);

        $jobTarget = ServiceJob::create([
            'reference' => 'SRV-2026-0011',
            'customer_id' => $this->customer->id,
            'customer_name' => 'Target Customer',
            'customer_email' => 'target@example.com',
            'customer_phone' => '08099887766',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Lenovo',
            'device_model' => 'ThinkPad',
            'service_type' => ServiceJob::TYPE_REPAIR,
            'reported_fault' => 'Screen',
            'status' => ServiceJob::STATUS_READY,
        ]);

        $newClaim = $claim->reassign($jobTarget, 'SRV-2026-0011', $this->owner, 'Customer stated deposit was for repair 11');

        $claim->refresh();
        $this->assertSame(BankTransactionClaim::STATUS_REVERSED, $claim->status);
        $this->assertSame($newClaim->reassigned_from_id, $claim->id);
        $this->assertSame('SRV-2026-0011', $newClaim->reference);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentEvidence;
use App\Models\PaymentVerification;
use App\Models\Product;
use App\Models\User;
use App\Services\PaymentVerificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentVerificationServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected PaymentVerificationService $verificationService;
    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->verificationService = app(PaymentVerificationService::class);

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->technician = User::where('email', 'technician@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();

        LaunchSetting::set('bank_name', 'First Bank of Nigeria', 'bank', 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', 'bank', 'Account Name');
        LaunchSetting::set('account_number', '0123456789', 'bank', 'Account Number');

        $category = Category::where('slug', 'laptops')->firstOrFail();
        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Verify Laptop',
            'slug' => 'verify-laptop',
            'brand' => 'Dell',
            'spec_summary' => '16GB RAM',
            'specifications' => [],
            'base_price_kobo' => 50000000,
            'is_published' => true,
        ]);

        Inventory::create([
            'product_id' => $this->product->id,
            'on_hand' => 10,
            'reserved' => 1,
        ]);
    }

    public function test_owner_verifies_payment_successfully(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0400',
            'customer_name' => 'Verifiable Customer',
            'customer_email' => 'verifiable@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        PaymentEvidence::create([
            'order_id' => $order->id,
            'transfer_reference' => 'TXN-987654',
            'amount_declared_kobo' => 50000000,
            'is_latest' => true,
        ]);

        $verifiedOrder = $this->verificationService->verifyPayment($order->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-REAL-CREDIT-001',
            'verified_amount_kobo' => 50000000,
            'staff_note' => 'Confirmed credit in online portal.',
        ], $this->owner);

        $this->assertSame(Order::PAYMENT_PAID, $verifiedOrder->payment_status);
        $this->assertSame(Order::EVIDENCE_APPROVED, $verifiedOrder->evidence_review_status);
        $this->assertSame(Order::FULFILMENT_PROCESSING, $verifiedOrder->fulfilment_status);
        $this->assertNotNull($verifiedOrder->paid_at);

        // Verification record in DB
        $this->assertDatabaseHas('payment_verifications', [
            'order_id' => $order->id,
            'staff_id' => $this->owner->id,
            'action' => 'approved',
            'bank_transaction_id' => 'NIP-REAL-CREDIT-001',
            'approved_credit_identifier' => 'first bank of nigeria:0123456789:NIP-REAL-CREDIT-001',
        ]);
    }

    public function test_sales_staff_can_also_verify_payment(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0401',
            'customer_name' => 'Sales Customer',
            'customer_email' => 'salescust@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        $verifiedOrder = $this->verificationService->verifyPayment($order->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-SALES-CREDIT-002',
            'verified_amount_kobo' => 50000000,
        ], $this->sales);

        $this->assertSame(Order::PAYMENT_PAID, $verifiedOrder->payment_status);
    }

    public function test_technician_is_forbidden_from_verifying_payment(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0402',
            'customer_name' => 'Tech Blocked',
            'customer_email' => 'techb@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        $this->expectException(AuthorizationException::class);
        $this->verificationService->verifyPayment($order->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-TECH-003',
            'verified_amount_kobo' => 50000000,
        ], $this->technician);
    }

    public function test_missing_attestation_blocks_verification(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0403',
            'customer_name' => 'No Attestation',
            'customer_email' => 'noatt@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Staff must explicitly attest');

        $this->verificationService->verifyPayment($order->id, [
            'staff_attestation' => false, // Missing attestation!
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-NOATT-004',
            'verified_amount_kobo' => 50000000,
        ], $this->owner);
    }

    public function test_amount_mismatch_blocks_verification(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0404',
            'customer_name' => 'Mismatch Customer',
            'customer_email' => 'mismatch@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000, // ₦500,000
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('does not match payable total');

        // Staff tries to verify only ₦400,000 for a ₦500,000 order
        $this->verificationService->verifyPayment($order->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-MISMATCH-005',
            'verified_amount_kobo' => 40000000, // Mismatched!
        ], $this->owner);
    }

    public function test_duplicate_bank_transaction_id_is_blocked(): void
    {
        $order1 = Order::create([
            'reference' => 'ASH-2026-0405',
            'customer_name' => 'Order One',
            'customer_email' => 'one@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        $order2 = Order::create([
            'reference' => 'ASH-2026-0406',
            'customer_name' => 'Order Two',
            'customer_email' => 'two@example.com',
            'customer_phone' => '08022334455',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        $this->verificationService->verifyPayment($order1->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-SHARED-TX-999',
            'verified_amount_kobo' => 50000000,
        ], $this->owner);

        // Attempting to credit Order 2 with the same transaction reference is blocked
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('has already been credited to another order');

        $this->verificationService->verifyPayment($order2->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-SHARED-TX-999',
            'verified_amount_kobo' => 50000000,
        ], $this->owner);
    }

    public function test_rejection_within_24h_reverts_to_awaiting_payment(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0407',
            'customer_name' => 'Reject Within 24h',
            'customer_email' => 'rej24@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(12), // 12 hours remaining
        ]);

        $rejectedOrder = $this->verificationService->rejectPayment($order->id, [
            'rejection_reason' => 'receipt_unclear',
            'staff_note' => 'Screenshot is blurry, unable to read session ID.',
        ], $this->owner);

        // Within 24 hours, reverts to awaiting_payment to allow re-upload
        $this->assertSame(Order::PAYMENT_AWAITING_PAYMENT, $rejectedOrder->payment_status);
        $this->assertSame(Order::EVIDENCE_REJECTED, $rejectedOrder->evidence_review_status);
        $this->assertSame(Order::STOCK_RESERVED, $rejectedOrder->stock_reservation_status);
    }

    public function test_rejection_after_24h_expires_order_and_releases_stock(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0408',
            'customer_name' => 'Reject After 24h',
            'customer_email' => 'rejover@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->subHours(2), // Overdue!
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'product_spec_summary' => $this->product->spec_summary,
            'unit_price_kobo' => 50000000,
            'quantity' => 1,
            'line_total_kobo' => 50000000,
        ]);

        $invBefore = $this->product->fresh()->inventory->reserved;
        $this->assertSame(1, $invBefore);

        $rejectedOrder = $this->verificationService->rejectPayment($order->id, [
            'rejection_reason' => 'transfer_not_found',
            'staff_note' => 'No matching funds received.',
        ], $this->owner);

        // After 24 hours, rejection transitions directly to Expired and releases stock
        $this->assertSame(Order::PAYMENT_EXPIRED, $rejectedOrder->payment_status);
        $this->assertSame(Order::EVIDENCE_REJECTED, $rejectedOrder->evidence_review_status);
        $this->assertSame(Order::STOCK_RELEASED, $rejectedOrder->stock_reservation_status);

        $invAfter = $this->product->fresh()->inventory->reserved;
        $this->assertSame(0, $invAfter); // 1 - 1 = 0
    }
}

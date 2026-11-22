<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BankTransactionClaim;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentEvidence;
use App\Models\PaymentVerification;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminOrderPaymentVerificationTest extends TestCase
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

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();
        $this->technician = User::where('email', 'technician@asatechub.local')->firstOrFail();
        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();

        LaunchSetting::set('bank_name', 'First Bank of Nigeria', LaunchSetting::GROUP_BANK, 'Bank Name');
        LaunchSetting::set('bank.name', 'First Bank of Nigeria', LaunchSetting::GROUP_BANK, 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', LaunchSetting::GROUP_BANK, 'Account Name');
        LaunchSetting::set('bank.account_name', 'ASATECHUB ENTERPRISE', LaunchSetting::GROUP_BANK, 'Account Name');
        LaunchSetting::set('account_number', '0123456789', LaunchSetting::GROUP_BANK, 'Account Number');
        LaunchSetting::set('bank.account_number', '0123456789', LaunchSetting::GROUP_BANK, 'Account Number');

        $category = Category::firstOrCreate(
            ['slug' => 'test-category'],
            ['name' => 'Test Category', 'is_active' => true]
        );

        $this->product = Product::firstOrCreate(
            ['slug' => 'verification-test-laptop'],
            [
                'category_id' => $category->id,
                'name' => 'Verification Test Laptop',
                'brand' => 'Dell',
                'spec_summary' => '16GB RAM',
                'specifications' => [],
                'base_price_kobo' => 35000000,
                'is_published' => true,
            ]
        );
    }

    private function createTestOrder(array $attributes = []): Order
    {
        $order = Order::create(array_merge([
            'reference' => 'ASH-2026-T' . random_int(1000, 9999),
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer.test@example.com',
            'customer_phone' => '08012345678',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 35000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 35000000,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_name' => 'ASATECHUB ENTERPRISE',
            'receiving_account_number' => '0123456789',
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ], $attributes));

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'product_spec_summary' => '16GB RAM, 512GB SSD',
            'unit_price_kobo' => 35000000,
            'quantity' => 1,
            'line_total_kobo' => 35000000,
        ]);

        PaymentEvidence::create([
            'order_id' => $order->id,
            'transfer_reference' => 'TXN-' . random_int(100000, 999999),
            'amount_declared_kobo' => 35000000,
            'is_latest' => true,
            'uploaded_at' => now(),
        ]);

        return $order;
    }

    public function test_technician_and_customer_cannot_access_payment_verification(): void
    {
        $order = $this->createTestOrder();

        // Technician Denied
        $this->actingAs($this->technician)
            ->get(route('admin.payment-verification'))
            ->assertStatus(403);

        $this->actingAs($this->technician)
            ->get(route('admin.payments.show', ['reference' => $order->reference]))
            ->assertStatus(403);

        // Customer Denied
        $this->actingAs($this->customer)
            ->get(route('admin.payment-verification'))
            ->assertStatus(403);
    }

    public function test_owner_and_sales_can_access_queue_and_review_screen(): void
    {
        $order = $this->createTestOrder();

        // Owner Access
        $this->actingAs($this->owner)
            ->get(route('admin.payment-verification'))
            ->assertStatus(200);

        $this->actingAs($this->owner)
            ->get(route('admin.payments.show', ['reference' => $order->reference]))
            ->assertStatus(200);

        // Sales Access
        $this->actingAs($this->sales)
            ->get(route('admin.payment-verification'))
            ->assertStatus(200);

        $this->actingAs($this->sales)
            ->get(route('admin.payments.show', ['reference' => $order->reference]))
            ->assertStatus(200);
    }

    public function test_owner_verifies_payment_against_order_snapshot_successfully(): void
    {
        $order = $this->createTestOrder();
        $bankTxId = 'FBN-SESSION-' . random_int(1000000, 9999999);

        $response = $this->actingAs($this->owner)
            ->post(route('admin.payments.verify', ['reference' => $order->reference]), [
                'staff_attestation' => true,
                'receiving_bank_name' => 'First Bank of Nigeria',
                'receiving_account_number' => '0123456789',
                'bank_transaction_id' => $bankTxId,
                'verified_amount_kobo' => 35000000,
                'staff_note' => 'Confirmed in online business portal.',
            ]);

        $response->assertRedirect(route('admin.payments.show', ['reference' => $order->reference]));
        $response->assertSessionHas('success');

        $order->refresh();
        $this->assertEquals(Order::PAYMENT_PAID, $order->payment_status);
        $this->assertEquals(Order::FULFILMENT_PROCESSING, $order->fulfilment_status);
        $this->assertEquals(Order::EVIDENCE_APPROVED, $order->evidence_review_status);
        $this->assertNotNull($order->paid_at);

        // Verify PaymentVerification record created
        $this->assertDatabaseHas('payment_verifications', [
            'order_id' => $order->id,
            'action' => 'approved',
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => $bankTxId,
            'verified_amount_kobo' => 35000000,
        ]);

        // Verify atomic BankTransactionClaim created
        $this->assertDatabaseHas('bank_transaction_claims', [
            'claimable_type' => 'order',
            'claimable_id' => $order->id,
            'bank_transaction_id' => $bankTxId,
            'status' => 'active',
        ]);
    }

    public function test_verification_rejects_missing_staff_attestation(): void
    {
        $order = $this->createTestOrder();

        $response = $this->actingAs($this->owner)
            ->post(route('admin.payments.verify', ['reference' => $order->reference]), [
                'staff_attestation' => false,
                'receiving_bank_name' => 'First Bank of Nigeria',
                'receiving_account_number' => '0123456789',
                'bank_transaction_id' => 'TX-12345',
                'verified_amount_kobo' => 35000000,
            ]);

        $response->assertSessionHasErrors('staff_attestation');
        $this->assertEquals(Order::PAYMENT_VERIFICATION_PENDING, $order->fresh()->payment_status);
    }

    public function test_verification_rejects_mismatched_amount(): void
    {
        $order = $this->createTestOrder(['total_amount_kobo' => 35000000]);

        $response = $this->actingAs($this->owner)
            ->post(route('admin.payments.verify', ['reference' => $order->reference]), [
                'staff_attestation' => true,
                'receiving_bank_name' => 'First Bank of Nigeria',
                'receiving_account_number' => '0123456789',
                'bank_transaction_id' => 'TX-12345',
                'verified_amount_kobo' => 25000000, // Short payment
            ]);

        $response->assertSessionHasErrors('verified_amount_kobo');
        $this->assertEquals(Order::PAYMENT_VERIFICATION_PENDING, $order->fresh()->payment_status);
    }

    public function test_verification_rejects_bank_mismatch_against_order_snapshot(): void
    {
        $order = $this->createTestOrder([
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
        ]);

        $response = $this->actingAs($this->owner)
            ->post(route('admin.payments.verify', ['reference' => $order->reference]), [
                'staff_attestation' => true,
                'receiving_bank_name' => 'Zenith Bank', // Mismatched bank
                'receiving_account_number' => '0123456789',
                'bank_transaction_id' => 'TX-ZENITH-1',
                'verified_amount_kobo' => 35000000,
            ]);

        $response->assertSessionHasErrors('receiving_bank_name');
        $this->assertEquals(Order::PAYMENT_VERIFICATION_PENDING, $order->fresh()->payment_status);
    }

    public function test_duplicate_bank_transaction_claim_rejected(): void
    {
        $order1 = $this->createTestOrder();
        $order2 = $this->createTestOrder();
        $bankTxId = 'FBN-DUP-' . random_int(100000, 999999);

        // Verify Order 1
        $this->actingAs($this->owner)
            ->post(route('admin.payments.verify', ['reference' => $order1->reference]), [
                'staff_attestation' => true,
                'receiving_bank_name' => 'First Bank of Nigeria',
                'receiving_account_number' => '0123456789',
                'bank_transaction_id' => $bankTxId,
                'verified_amount_kobo' => 35000000,
            ])
            ->assertRedirect();

        // Attempting to reuse same bank transaction ID for Order 2 must fail
        $response = $this->actingAs($this->owner)
            ->post(route('admin.payments.verify', ['reference' => $order2->reference]), [
                'staff_attestation' => true,
                'receiving_bank_name' => 'First Bank of Nigeria',
                'receiving_account_number' => '0123456789',
                'bank_transaction_id' => $bankTxId,
                'verified_amount_kobo' => 35000000,
            ]);

        $response->assertSessionHasErrors('bank_transaction_id');
        $this->assertEquals(Order::PAYMENT_VERIFICATION_PENDING, $order2->fresh()->payment_status);
    }

    public function test_staff_can_reject_evidence_with_reason(): void
    {
        $order = $this->createTestOrder();

        $response = $this->actingAs($this->sales)
            ->post(route('admin.payments.reject', ['reference' => $order->reference]), [
                'rejection_reason' => 'transfer_not_found',
                'staff_note' => 'Searched official statement for 24h period, transaction not found.',
            ]);

        $response->assertRedirect(route('admin.payments.show', ['reference' => $order->reference]));

        $order->refresh();
        $this->assertEquals(Order::EVIDENCE_REJECTED, $order->evidence_review_status);
        $this->assertEquals(Order::PAYMENT_AWAITING_PAYMENT, $order->payment_status);

        $this->assertDatabaseHas('payment_verifications', [
            'order_id' => $order->id,
            'action' => 'rejected',
            'rejection_reason' => 'transfer_not_found',
        ]);
    }

    public function test_legacy_order_without_snapshot_requires_manual_reconciliation_note(): void
    {
        $order = $this->createTestOrder([
            'receiving_bank_name' => null,
            'receiving_account_name' => null,
            'receiving_account_number' => null,
        ]);

        $bankTxId = 'FBN-LEGACY-' . random_int(100000, 999999);

        // Fails if staff note is missing
        $response = $this->actingAs($this->owner)
            ->post(route('admin.payments.verify', ['reference' => $order->reference]), [
                'staff_attestation' => true,
                'receiving_bank_name' => 'First Bank of Nigeria',
                'receiving_account_number' => '0123456789',
                'bank_transaction_id' => $bankTxId,
                'verified_amount_kobo' => 35000000,
                'staff_note' => '', // Missing note for legacy reconciliation
            ]);

        $response->assertSessionHasErrors('staff_note');

        // Succeeds with explicit reconciliation note
        $successResponse = $this->actingAs($this->owner)
            ->post(route('admin.payments.verify', ['reference' => $order->reference]), [
                'staff_attestation' => true,
                'receiving_bank_name' => 'First Bank of Nigeria',
                'receiving_account_number' => '0123456789',
                'bank_transaction_id' => $bankTxId,
                'verified_amount_kobo' => 35000000,
                'staff_note' => 'Manually verified against historical November 2026 First Bank corporate statement.',
            ]);

        $successResponse->assertRedirect();
        $this->assertEquals(Order::PAYMENT_PAID, $order->fresh()->payment_status);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'legacy_order_payment_reconciled',
            'auditable_id' => $order->id,
        ]);
    }
}

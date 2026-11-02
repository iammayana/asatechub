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
use App\Operations\OrderExpiryOperation;
use App\Services\CheckoutService;
use App\Services\PaymentEvidenceService;
use App\Services\PaymentVerificationService;
use App\Support\GuestTokenManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ConcurrencyAndIntegrityTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected Product $product;
    protected Inventory $inventory;
    protected CheckoutService $checkoutService;
    protected PaymentVerificationService $verificationService;

    protected function setUp(): void
    {
        parent::setUp();

        $this->checkoutService = app(CheckoutService::class);
        $this->verificationService = app(PaymentVerificationService::class);

        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
        $this->sales = User::where('email', 'sales@asatechub.local')->firstOrFail();

        LaunchSetting::set('bank_name', 'First Bank of Nigeria', 'bank', 'Bank Name');
        LaunchSetting::set('account_name', 'ASATECHUB ENTERPRISE', 'bank', 'Account Name');
        LaunchSetting::set('account_number', '0123456789', 'bank', 'Account Number');
        LaunchSetting::set('delivery_fee_kaduna_kobo', '550000', 'delivery', 'Delivery Fee Kaduna');

        $category = Category::where('slug', 'laptops')->firstOrFail();
        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Concurrency Laptop',
            'slug' => 'concurrency-laptop',
            'brand' => 'Dell',
            'spec_summary' => '16GB RAM',
            'specifications' => [],
            'base_price_kobo' => 50000000,
            'is_published' => true,
        ]);

        $this->inventory = Inventory::create([
            'product_id' => $this->product->id,
            'on_hand' => 1, // EXACTLY 1 UNIT ON HAND
            'reserved' => 0,
        ]);
    }

    public function test_competing_checkouts_for_final_unit_prevents_oversell(): void
    {
        $payload1 = [
            'idempotency_key' => 'compete-key-1',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'customer_name' => 'Buyer One',
            'customer_email' => 'buyer1@example.com',
            'customer_phone' => '08011111111',
            'fulfilment_type' => 'collection',
        ];

        $payload2 = [
            'idempotency_key' => 'compete-key-2',
            'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
            'customer_name' => 'Buyer Two',
            'customer_email' => 'buyer2@example.com',
            'customer_phone' => '08022222222',
            'fulfilment_type' => 'collection',
        ];

        // First customer places order and takes the final unit
        $result1 = $this->checkoutService->placeOrder($payload1);
        $this->assertInstanceOf(Order::class, $result1->order);

        $this->inventory->refresh();
        $this->assertSame(1, $this->inventory->reserved);
        $this->assertSame(0, $this->inventory->available); // Sold out!

        // Second customer places order immediately after -> MUST BE REJECTED!
        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('does not have sufficient stock available');

        $this->checkoutService->placeOrder($payload2);
    }

    public function test_concurrent_payment_verification_of_same_order_is_idempotent(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0500',
            'customer_name' => 'Concurrent Order',
            'customer_email' => 'conc@example.com',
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

        $verificationData = [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-CONCURRENT-TX-001',
            'verified_amount_kobo' => 50000000,
        ];

        // First staff verifies
        $orderFirst = $this->verificationService->verifyPayment($order->id, $verificationData, $this->owner);
        $this->assertSame(Order::PAYMENT_PAID, $orderFirst->payment_status);

        // Second staff tries to verify simultaneously -> idempotent return, no error, no duplicate record
        $orderSecond = $this->verificationService->verifyPayment($order->id, $verificationData, $this->sales);
        $this->assertSame(Order::PAYMENT_PAID, $orderSecond->payment_status);

        // Database must have exactly ONE verification record
        $this->assertSame(1, PaymentVerification::where('order_id', $order->id)->count());
    }

    public function test_two_staff_allocating_same_bank_credit_to_different_orders_fails_at_db_level(): void
    {
        $order1 = Order::create([
            'reference' => 'ASH-2026-0501',
            'customer_name' => 'Order A',
            'customer_email' => 'a@example.com',
            'customer_phone' => '08011111111',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'expires_at' => now()->addHours(24),
        ]);

        $order2 = Order::create([
            'reference' => 'ASH-2026-0502',
            'customer_name' => 'Order B',
            'customer_email' => 'b@example.com',
            'customer_phone' => '08022222222',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'expires_at' => now()->addHours(24),
        ]);

        $bankCreditId = PaymentVerification::buildApprovedCreditIdentifier(
            'First Bank of Nigeria',
            '0123456789',
            'NIP-RACE-TX-777'
        );

        // Staff 1 commits verification for Order 1
        PaymentVerification::create([
            'order_id' => $order1->id,
            'staff_id' => $this->owner->id,
            'action' => 'approved',
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-RACE-TX-777',
            'verified_amount_kobo' => 50000000,
            'approved_credit_identifier' => $bankCreditId,
        ]);

        // Staff 2 attempts to insert the same approved credit identifier for Order 2
        $this->expectException(QueryException::class);
        PaymentVerification::create([
            'order_id' => $order2->id,
            'staff_id' => $this->sales->id,
            'action' => 'approved',
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'NIP-RACE-TX-777',
            'verified_amount_kobo' => 50000000,
            'approved_credit_identifier' => $bankCreditId, // UNIQUE INDEX VIOLATION!
        ]);
    }

    public function test_database_rollback_after_failure_leaves_no_corrupted_state(): void
    {
        $this->inventory->refresh();
        $reservedBefore = $this->inventory->reserved;

        try {
            DB::transaction(function () {
                // Reserve stock
                $this->inventory->reserved += 1;
                $this->inventory->save();

                // Force an unexpected failure
                throw new \RuntimeException('Simulated unexpected worker failure.');
            });
        } catch (\RuntimeException $e) {
            // Expected
        }

        $this->inventory->refresh();
        // Invariant: rollback must restore original reserved balance
        $this->assertSame($reservedBefore, $this->inventory->reserved);
    }

    public function test_evidence_submission_racing_with_expiry_is_safely_expired_and_not_rolled_back(): void
    {
        Storage::fake('private');
        $evidenceService = app(PaymentEvidenceService::class);
        $tokenData = GuestTokenManager::generateToken();

        $order = Order::create([
            'reference' => 'ASH-2026-0903',
            'guest_token_hash' => $tokenData['hash'],
            'customer_name' => 'Racing Customer',
            'customer_email' => 'racing@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_NONE,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->subMinute(), // 1 minute overdue!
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

        $this->inventory->reserved = 1;
        $this->inventory->save();

        $file = UploadedFile::fake()->create('receipt.pdf', 500);

        try {
            $evidenceService->submitEvidence($order->id, [
                'raw_guest_token' => $tokenData['token'],
                'transfer_reference' => 'LATE_NARRATION_123',
                'amount_declared_kobo' => 50000000,
            ], $file);
            $this->fail('Expected ValidationException was not thrown on overdue submission.');
        } catch (ValidationException $e) {
            // Assert exception was caught
            $this->assertArrayHasKey('evidence', $e->errors());
        }

        // CRITICAL INVARIANT: The ValidationException MUST NOT have rolled back the finalized expiry!
        $order->refresh();
        $this->assertSame(Order::PAYMENT_EXPIRED, $order->payment_status);
        $this->assertSame(Order::STOCK_RELEASED, $order->stock_reservation_status);

        $this->inventory->refresh();
        $this->assertSame(0, $this->inventory->reserved); // Stock reservation was released!
    }

    public function test_evidence_rejection_racing_with_expiry_releases_stock_exactly_once(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0904',
            'customer_name' => 'Overdue Review',
            'customer_email' => 'overdue_rev@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->subHours(2), // 2 hours past deadline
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

        $this->inventory->reserved = 1;
        $this->inventory->save();

        // First staff rejection: transitions directly to expired and releases stock
        $rejectedOrder = $this->verificationService->rejectPayment($order->id, [
            'rejection_reason' => 'transfer_not_found',
            'staff_note' => 'Funds never arrived.',
        ], $this->owner);

        $this->assertSame(Order::PAYMENT_EXPIRED, $rejectedOrder->payment_status);
        $this->assertSame(Order::STOCK_RELEASED, $rejectedOrder->stock_reservation_status);

        $this->inventory->refresh();
        $this->assertSame(0, $this->inventory->reserved);

        // Repeated/redundant invocation must be idempotent and NEVER release stock twice
        OrderExpiryOperation::execute($order->id, 'system', null, 'Duplicate expiry call attempt');

        $this->inventory->refresh();
        $this->assertSame(0, $this->inventory->reserved); // Stays at 0, no negative clamping!
    }
}

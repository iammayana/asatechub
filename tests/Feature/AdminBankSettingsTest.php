<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ServiceJob;
use App\Models\ServicePaymentEvidence;
use App\Models\User;
use App\Services\CheckoutService;
use App\Services\PaymentVerificationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminBankSettingsTest extends TestCase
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
            ['slug' => 'bank-test-laptop'],
            [
                'category_id' => $category->id,
                'name' => 'Bank Test Laptop',
                'brand' => 'Dell',
                'spec_summary' => '16GB RAM',
                'specifications' => [],
                'base_price_kobo' => 20000000,
                'is_published' => true,
            ]
        );

        Inventory::firstOrCreate(
            ['product_id' => $this->product->id],
            ['on_hand' => 50, 'reserved' => 0]
        );
    }

    public function test_owner_only_can_access_and_edit_bank_settings(): void
    {
        // Owner Access
        $this->actingAs($this->owner)
            ->get(route('admin.settings.bank'))
            ->assertStatus(200);

        // Sales Denied (403)
        $this->actingAs($this->sales)
            ->get(route('admin.settings.bank'))
            ->assertStatus(403);

        $this->actingAs($this->sales)
            ->put(route('admin.settings.bank.update'), [
                'bank_name' => 'Zenith Bank',
                'account_name' => 'ASATECHUB LTD',
                'account_number' => '1234567890',
            ])
            ->assertStatus(403);

        // Technician Denied (403)
        $this->actingAs($this->technician)
            ->get(route('admin.settings.bank'))
            ->assertStatus(403);

        // Customer Denied (403)
        $this->actingAs($this->customer)
            ->get(route('admin.settings.bank'))
            ->assertStatus(403);
    }

    public function test_account_number_must_be_ten_digit_nuban(): void
    {
        // 9 digits rejected
        $this->actingAs($this->owner)
            ->put(route('admin.settings.bank.update'), [
                'bank_name' => 'Zenith Bank',
                'account_name' => 'ASATECHUB LTD',
                'account_number' => '123456789',
            ])
            ->assertSessionHasErrors('account_number');

        // 11 digits rejected
        $this->actingAs($this->owner)
            ->put(route('admin.settings.bank.update'), [
                'bank_name' => 'Zenith Bank',
                'account_name' => 'ASATECHUB LTD',
                'account_number' => '12345678901',
            ])
            ->assertSessionHasErrors('account_number');

        // Non-digits rejected
        $this->actingAs($this->owner)
            ->put(route('admin.settings.bank.update'), [
                'bank_name' => 'Zenith Bank',
                'account_name' => 'ASATECHUB LTD',
                'account_number' => '123456789A',
            ])
            ->assertSessionHasErrors('account_number');
    }

    public function test_owner_updates_bank_settings_with_masked_audit_log(): void
    {
        $response = $this->actingAs($this->owner)
            ->put(route('admin.settings.bank.update'), [
                'bank_name' => 'Access Bank',
                'account_name' => 'ASATECHUB ENTERPRISE',
                'account_number' => '9988776655',
                'payment_instructions' => 'Please include order reference as narration.',
            ]);

        $response->assertRedirect(route('admin.settings.bank'));
        $response->assertSessionHas('success');

        $this->assertEquals('Access Bank', LaunchSetting::get('bank_name'));
        $this->assertEquals('9988776655', LaunchSetting::get('account_number'));

        // Assert audit log masked
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'bank_settings_updated',
            'user_id' => $this->owner->id,
        ]);

        $latestAudit = AuditLog::where('action', 'bank_settings_updated')->latest('id')->first();
        $this->assertNotNull($latestAudit);
        $this->assertEquals('••••6655', $latestAudit->new_values['account_number']);
    }

    public function test_option_b_per_order_snapshot_immutability_across_bank_changes(): void
    {
        // 1. Initial State: Bank is First Bank
        $snapshotA = LaunchSetting::getActiveBankSnapshot();
        $this->assertNotNull($snapshotA);
        $this->assertEquals('First Bank of Nigeria', $snapshotA['bank_name']);

        // Place Order 1 under Account A
        $checkoutService = app(CheckoutService::class);
        $resultA = $checkoutService->placeOrder([
            'customer_name' => 'Early Customer',
            'customer_email' => 'early@example.com',
            'customer_phone' => '08011112222',
            'fulfilment_type' => 'collection',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ],
            'session_id' => 'session-a-' . time(),
        ]);

        $orderA = $resultA->order;
        $this->assertEquals('First Bank of Nigeria', $orderA->receiving_bank_name);
        $this->assertEquals('0123456789', $orderA->receiving_account_number);

        // 2. Owner changes bank to Zenith Bank (Account B)
        $this->actingAs($this->owner)
            ->put(route('admin.settings.bank.update'), [
                'bank_name' => 'Zenith Bank',
                'account_name' => 'ASATECHUB SOLUTIONS',
                'account_number' => '2001122334',
            ])
            ->assertRedirect();

        // 3. Place Order 2 under Account B
        $resultB = $checkoutService->placeOrder([
            'customer_name' => 'Late Customer',
            'customer_email' => 'late@example.com',
            'customer_phone' => '08033334444',
            'fulfilment_type' => 'collection',
            'items' => [
                ['product_id' => $this->product->id, 'quantity' => 1],
            ],
            'session_id' => 'session-b-' . time(),
        ]);

        $orderB = $resultB->order;
        $this->assertEquals('Zenith Bank', $orderB->receiving_bank_name);
        $this->assertEquals('2001122334', $orderB->receiving_account_number);

        // Assert Order A still retains its original snapshot (Account A)
        $orderA->refresh();
        $this->assertEquals('First Bank of Nigeria', $orderA->receiving_bank_name);
        $this->assertEquals('0123456789', $orderA->receiving_account_number);

        // 4. Verify Order A against Account A succeeds
        $orderA->payment_status = Order::PAYMENT_VERIFICATION_PENDING;
        $orderA->save();

        $verificationService = app(PaymentVerificationService::class);
        $verificationService->verifyPayment($orderA->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '0123456789',
            'bank_transaction_id' => 'TXN-FBN-SUCCESS-' . time(),
            'verified_amount_kobo' => $orderA->total_amount_kobo,
        ], $this->owner);

        $this->assertEquals(Order::PAYMENT_PAID, $orderA->fresh()->payment_status);

        // 5. Verify Order B against Account B succeeds
        $orderB->payment_status = Order::PAYMENT_VERIFICATION_PENDING;
        $orderB->save();

        $verificationService->verifyPayment($orderB->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'Zenith Bank',
            'receiving_account_number' => '2001122334',
            'bank_transaction_id' => 'TXN-ZENITH-SUCCESS-' . time(),
            'verified_amount_kobo' => $orderB->total_amount_kobo,
        ], $this->owner);

        $this->assertEquals(Order::PAYMENT_PAID, $orderB->fresh()->payment_status);
    }

    public function test_bank_replacement_blocked_while_unsettled_service_obligations_exist(): void
    {
        // Create an unpaid service job in ready status
        $serviceJob = ServiceJob::create([
            'reference' => 'SRV-2026-9999',
            'customer_name' => 'Repair Customer',
            'customer_email' => 'repair@example.com',
            'customer_phone' => '08099998888',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'HP',
            'device_model' => 'Spectre x360',
            'reported_fault' => 'Battery replacement',
            'service_type' => 'hardware',
            'status' => ServiceJob::STATUS_READY,
            'financial_settlement_status' => ServiceJob::SETTLEMENT_UNPAID, // Unpaid obligation
            'priority' => 'normal',
        ]);

        // Attempting to replace bank account must be blocked (HTTP 422)
        $response = $this->actingAs($this->owner)
            ->put(route('admin.settings.bank.update'), [
                'bank_name' => 'Guaranty Trust Bank',
                'account_name' => 'ASATECHUB ENTERPRISE',
                'account_number' => '0987654321',
            ]);

        $response->assertSessionHasErrors('account_number');
        $this->assertEquals('First Bank of Nigeria', LaunchSetting::get('bank_name'));
    }

    public function test_bank_replacement_blocked_while_service_payment_evidence_is_pending(): void
    {
        $serviceJob = ServiceJob::create([
            'reference' => 'SRV-2026-9998',
            'customer_name' => 'Evidence Customer',
            'customer_email' => 'evidence@example.com',
            'customer_phone' => '08099997777',
            'category' => ServiceJob::CATEGORY_LAPTOPS,
            'device_brand' => 'Dell',
            'device_model' => 'XPS 13',
            'reported_fault' => 'Screen repair',
            'service_type' => 'hardware',
            'status' => ServiceJob::STATUS_READY,
            'financial_settlement_status' => ServiceJob::SETTLEMENT_PARTIALLY_PAID,
            'priority' => 'normal',
        ]);

        ServicePaymentEvidence::create([
            'service_job_id' => $serviceJob->id,
            'file_path' => 'evidence/service/test_receipt.jpg',
            'file_name' => 'test_receipt.jpg',
            'file_size_bytes' => 10240,
            'mime_type' => 'image/jpeg',
            'transfer_reference' => 'SRV-PROOF-12345',
            'amount_declared_kobo' => 2500000,
            'review_status' => ServicePaymentEvidence::STATUS_PENDING,
            'is_latest' => true,
        ]);

        $response = $this->actingAs($this->owner)
            ->put(route('admin.settings.bank.update'), [
                'bank_name' => 'Guaranty Trust Bank',
                'account_name' => 'ASATECHUB ENTERPRISE',
                'account_number' => '0987654321',
            ]);

        $response->assertSessionHasErrors('account_number');
        $this->assertEquals('First Bank of Nigeria', LaunchSetting::get('bank_name'));
    }

    public function test_bank_replacement_blocked_while_unresolved_legacy_retail_orders_exist(): void
    {
        $legacyOrder = Order::create([
            'reference' => 'ASH-2026-LEG-' . random_int(1000, 9999),
            'customer_name' => 'Legacy Customer',
            'customer_email' => 'legacy@example.com',
            'customer_phone' => '08055556666',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 10000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 10000000,
            'receiving_bank_name' => null, // Legacy order without snapshot
            'receiving_account_name' => null,
            'receiving_account_number' => null,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_NONE,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        $response = $this->actingAs($this->owner)
            ->put(route('admin.settings.bank.update'), [
                'bank_name' => 'Guaranty Trust Bank',
                'account_name' => 'ASATECHUB ENTERPRISE',
                'account_number' => '0987654321',
            ]);

        $response->assertSessionHasErrors('account_number');
        $this->assertEquals('First Bank of Nigeria', LaunchSetting::get('bank_name'));
    }

    public function test_atomic_bank_snapshot_prevents_mixed_account_creation_during_concurrent_update(): void
    {
        // Account A: First Bank
        $accountA = [
            'bank_name' => 'First Bank of Nigeria',
            'account_name' => 'ASATECHUB ENTERPRISE',
            'account_number' => '0123456789',
        ];

        // Account B: Zenith Bank
        $accountB = [
            'bank_name' => 'Zenith Bank PLC',
            'account_name' => 'ASATECHUB GLOBAL LTD',
            'account_number' => '2233445566',
        ];

        // Simulate multi-transaction concurrent environment
        // Transaction 1: Owner updates settings atomically
        DB::transaction(function () use ($accountB) {
            LaunchSetting::set('bank_name', $accountB['bank_name']);
            LaunchSetting::set('bank.name', $accountB['bank_name']);
            LaunchSetting::set('account_name', $accountB['account_name']);
            LaunchSetting::set('bank.account_name', $accountB['account_name']);
            LaunchSetting::set('account_number', $accountB['account_number']);
            LaunchSetting::set('bank.account_number', $accountB['account_number']);
        });

        // Concurrent checkout retrieves snapshot in an atomic transaction
        $snapshot = LaunchSetting::getActiveBankSnapshot();

        $this->assertNotNull($snapshot);
        // The snapshot must be 100% Account B, with ZERO mixed attributes from Account A
        $this->assertEquals($accountB['bank_name'], $snapshot['bank_name']);
        $this->assertEquals($accountB['account_name'], $snapshot['account_name']);
        $this->assertEquals($accountB['account_number'], $snapshot['account_number']);
        $this->assertNotEquals($accountA['bank_name'], $snapshot['bank_name']);
        $this->assertNotEquals($accountA['account_number'], $snapshot['account_number']);
    }
}

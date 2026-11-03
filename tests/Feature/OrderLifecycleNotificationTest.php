<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\SendOrderNotificationJob;
use App\Mail\Orders\CancellationRequestedMailable;
use App\Mail\Orders\OrderCancelledMailable;
use App\Mail\Orders\OrderExpiredMailable;
use App\Mail\Orders\OrderPlacedMailable;
use App\Mail\Orders\PaymentEvidenceRejectedMailable;
use App\Mail\Orders\PaymentEvidenceSubmittedStaffMailable;
use App\Mail\Orders\PaymentVerifiedMailable;
use App\Models\Inventory;
use App\Models\LaunchSetting;
use App\Models\Order;
use App\Models\OrderNotification;
use App\Models\PaymentEvidence;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Operations\OrderCancellationOperation;
use App\Operations\OrderExpiryOperation;
use App\Services\CheckoutService;
use App\Services\OrderNotificationService;
use App\Services\PaymentEvidenceService;
use App\Services\PaymentVerificationService;
use App\Support\GuestTokenManager;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderLifecycleNotificationTest extends TestCase
{
    use DatabaseTransactions;

    private User $ownerUser;
    private User $salesUser;
    private User $technicianUser;
    private Product $laptop;
    private ?string $latestGuestToken = null;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Roles & Staff
        $ownerRole = Role::where('name', 'owner')->firstOrFail();
        $salesRole = Role::where('name', 'sales')->firstOrFail();
        $techRole = Role::where('name', 'technician')->firstOrFail();

        $this->ownerUser = User::where('email', 'owner@asatechub.local')->first()
            ?? User::firstOrCreate(['email' => 'owner@asatechub.com'], [
                'name' => 'Owner Admin',
                'role_id' => $ownerRole->id,
                'is_active' => true,
                'password' => bcrypt('Password123!'),
            ]);

        $this->salesUser = User::where('email', 'sales@asatechub.local')->first()
            ?? User::firstOrCreate(['email' => 'sales@asatechub.com'], [
                'name' => 'Sales Agent',
                'role_id' => $salesRole->id,
                'is_active' => true,
                'password' => bcrypt('Password123!'),
            ]);

        $this->technicianUser = User::where('email', 'technician@asatechub.local')->first()
            ?? User::firstOrCreate(['email' => 'tech@asatechub.com'], [
                'name' => 'Repair Tech',
                'role_id' => $techRole->id,
                'is_active' => true,
                'password' => bcrypt('Password123!'),
            ]);

        // 2. Launch Settings
        LaunchSetting::set('bank.name', 'First Bank of Nigeria', LaunchSetting::GROUP_BANK);
        LaunchSetting::set('bank.account_name', 'ASATECHUB ENTERPRISES', LaunchSetting::GROUP_BANK);
        LaunchSetting::set('bank.account_number', '3099999999', LaunchSetting::GROUP_BANK);
        LaunchSetting::set('delivery_fee_kaduna_kobo', '250000', LaunchSetting::GROUP_DELIVERY);

        // 3. Category, Product & Inventory
        $category = \App\Models\Category::firstOrCreate(
            ['slug' => 'laptops'],
            ['name' => 'Laptops', 'description' => 'Test Laptops']
        );

        $this->laptop = Product::firstOrCreate(
            ['slug' => 'hp-elitebook-840-g10-notif-test'],
            [
                'category_id' => $category->id,
                'name' => 'HP EliteBook 840 G10',
                'brand' => 'HP',
                'model' => 'EliteBook 840 G10',
                'condition' => 'brand_new',
                'spec_summary' => '16GB RAM, 512GB SSD',
                'specifications' => ['ram' => '16GB', 'storage' => '512GB SSD'],
                'base_price_kobo' => 85000000,
                'compare_at_price_kobo' => 90000000,
                'cost_price_kobo' => 75000000,
                'is_published' => true,
                'is_featured' => true,
            ]
        );

        Inventory::updateOrCreate(
            ['product_id' => $this->laptop->id],
            [
                'on_hand' => 10,
                'reserved' => 0,
                'reorder_threshold' => 2,
            ]
        );

        Storage::fake('private');
    }

    /**
     * Helper to create an order via CheckoutService.
     */
    private function createTestOrder(?string $email = 'customer@example.com'): Order
    {
        $service = app(CheckoutService::class);
        $result = $service->placeOrder([
            'customer_name' => 'Fatima Yusuf',
            'customer_email' => $email,
            'customer_phone' => '08012345678',
            'fulfilment_type' => 'delivery',
            'delivery_address' => '12 Independence Way',
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna',
            'items' => [
                [
                    'product_id' => $this->laptop->id,
                    'quantity' => 1,
                ],
            ],
        ]);

        $this->latestGuestToken = $result->rawGuestToken;

        return $result->order;
    }

    // =========================================================================
    // 1. Role Security Checks (AGENTS.md §4: Technician Assigned-Jobs-Only)
    // =========================================================================

    public function test_technician_is_forbidden_403_from_customer_order_tracking_page(): void
    {
        $order = $this->createTestOrder();

        $response = $this->actingAs($this->technicianUser)
            ->get("/orders/{$order->reference}");

        $response->assertStatus(403);
    }

    public function test_technician_is_forbidden_403_from_customer_order_receipt(): void
    {
        $order = $this->createTestOrder();
        $order->payment_status = Order::PAYMENT_PAID;
        $order->save();

        $response = $this->actingAs($this->technicianUser)
            ->get("/orders/{$order->reference}/receipt");

        $response->assertStatus(403);
    }

    public function test_owner_and_sales_can_access_customer_order_and_receipt(): void
    {
        $order = $this->createTestOrder();
        $order->payment_status = Order::PAYMENT_PAID;
        $order->save();

        // Owner access
        $this->actingAs($this->ownerUser)
            ->get("/orders/{$order->reference}")
            ->assertStatus(200);

        $this->actingAs($this->ownerUser)
            ->get("/orders/{$order->reference}/receipt")
            ->assertStatus(200);

        // Sales access
        $this->actingAs($this->salesUser)
            ->get("/orders/{$order->reference}")
            ->assertStatus(200);

        $this->actingAs($this->salesUser)
            ->get("/orders/{$order->reference}/receipt")
            ->assertStatus(200);
    }

    // =========================================================================
    // 2. Lifecycle Mail Notifications & Outbox Verifications
    // =========================================================================

    public function test_order_placed_dispatches_outbox_record_and_mail(): void
    {
        Mail::fake();

        $order = $this->createTestOrder('musa@example.com');

        // Check Outbox Record
        $notification = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_ORDER_PLACED)
            ->first();

        $this->assertNotNull($notification);
        $this->assertEquals('musa@example.com', $notification->recipient_email);
        $this->assertEquals('customer', $notification->recipient_role);

        // Process Job synchronously to verify Mail sending
        (new SendOrderNotificationJob($notification->id))->handle();

        $notification->refresh();
        $this->assertEquals(OrderNotification::STATUS_SENT, $notification->status);
        $this->assertNotNull($notification->sent_at);

        // Verify Mail
        Mail::assertSent(OrderPlacedMailable::class, function ($mail) use ($order) {
            $this->assertEquals($order->id, $mail->order->id);

            // Verify Header & Reference
            $html = $mail->render();
            $this->assertStringContainsString($order->reference, $html);
            $this->assertStringContainsString('Order received', $html);
            $this->assertStringContainsString('ASATECHUB', $html);

            // Crucial: Never include full bank account number in email body (email.html rule)
            $this->assertStringNotContainsString('3099999999', $html);

            return true;
        });
    }

    public function test_payment_evidence_submission_notifies_authorized_staff(): void
    {
        Mail::fake();

        $order = $this->createTestOrder('buyer@example.com');

        $file = UploadedFile::fake()->create('proof.pdf', 500, 'application/pdf');

        $evidenceService = app(PaymentEvidenceService::class);
        $evidenceService->submitEvidence($order->id, [
            'transfer_reference' => 'FBN-TX-998811',
            'amount_declared_kobo' => $order->total_amount_kobo,
            'raw_guest_token' => $this->latestGuestToken,
        ], $file);

        // Authorized staff (Owner and Sales) should both receive outbox records
        $staffNotifications = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_EVIDENCE_SUBMITTED)
            ->get();

        $this->assertGreaterThanOrEqual(2, $staffNotifications->count());
        $recipientEmails = $staffNotifications->pluck('recipient_email')->all();
        $this->assertContains($this->ownerUser->email, $recipientEmails);
        $this->assertContains($this->salesUser->email, $recipientEmails);
        // Crucial: Technician must NOT be notified
        $this->assertNotContains($this->technicianUser->email, $recipientEmails);

        // Process staff notification job
        $staffNotif = $staffNotifications->first();
        (new SendOrderNotificationJob($staffNotif->id))->handle();

        Mail::assertSent(PaymentEvidenceSubmittedStaffMailable::class, function ($mail) use ($order) {
            $html = $mail->render();
            $this->assertStringContainsString($order->reference, $html);
            $this->assertStringContainsString('FBN-TX-998811', $html);
            $this->assertStringContainsString('Verification Pending', $html);
            $this->assertStringContainsString('/admin/payments', $html);
            return true;
        });
    }

    public function test_payment_verification_dispatches_payment_verified_mail(): void
    {
        Mail::fake();

        $order = $this->createTestOrder('buyer@example.com');

        // Transition to verification pending
        $order->payment_status = Order::PAYMENT_VERIFICATION_PENDING;
        $order->evidence_review_status = Order::EVIDENCE_PENDING;
        $order->save();

        PaymentEvidence::create([
            'order_id' => $order->id,
            'transfer_reference' => 'TX-100200300',
            'amount_declared_kobo' => $order->total_amount_kobo,
            'is_latest' => true,
        ]);

        $verificationService = app(PaymentVerificationService::class);
        $verificationService->verifyPayment($order->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '3099999999',
            'bank_transaction_id' => 'BNK-VERIFIED-777',
            'verified_amount_kobo' => $order->total_amount_kobo,
        ], $this->ownerUser);

        $notification = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_PAYMENT_VERIFIED)
            ->first();

        $this->assertNotNull($notification);
        $this->assertEquals('buyer@example.com', $notification->recipient_email);

        (new SendOrderNotificationJob($notification->id))->handle();

        Mail::assertSent(PaymentVerifiedMailable::class, function ($mail) use ($order) {
            $html = $mail->render();
            $this->assertStringContainsString($order->reference, $html);
            $this->assertStringContainsString('Payment verified', $html);
            $this->assertStringContainsString("/orders/{$order->reference}/receipt", $html);
            return true;
        });
    }

    public function test_payment_rejection_dispatches_evidence_rejected_mail(): void
    {
        Mail::fake();

        $order = $this->createTestOrder('buyer@example.com');
        $order->payment_status = Order::PAYMENT_VERIFICATION_PENDING;
        $order->evidence_review_status = Order::EVIDENCE_PENDING;
        $order->save();

        $verificationService = app(PaymentVerificationService::class);
        $verificationService->rejectPayment($order->id, [
            'rejection_reason' => 'amount_mismatch',
            'staff_note' => 'Paid ₦50,000 instead of total',
        ], $this->ownerUser);

        $notification = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_EVIDENCE_REJECTED)
            ->first();

        $this->assertNotNull($notification);
        $this->assertEquals('amount_mismatch', $notification->metadata['reason']);

        (new SendOrderNotificationJob($notification->id))->handle();

        Mail::assertSent(PaymentEvidenceRejectedMailable::class, function ($mail) use ($order) {
            $html = $mail->render();
            $this->assertStringContainsString($order->reference, $html);
            $this->assertStringContainsString('Payment could not be verified', $html);
            $this->assertStringContainsString('Amount does not match payable total', $html);
            $this->assertStringContainsString("/orders/{$order->reference}", $html);
            return true;
        });
    }

    public function test_order_expiry_dispatches_order_expired_mail(): void
    {
        Mail::fake();

        $order = $this->createTestOrder('buyer@example.com');

        // Execute expiry
        OrderExpiryOperation::execute($order->id, 'system', null, 'Test expired order');

        $notification = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_ORDER_EXPIRED)
            ->first();

        $this->assertNotNull($notification);

        (new SendOrderNotificationJob($notification->id))->handle();

        Mail::assertSent(OrderExpiredMailable::class, function ($mail) use ($order) {
            $html = $mail->render();
            $this->assertStringContainsString($order->reference, $html);
            $this->assertStringContainsString('Order expired', $html);
            $this->assertStringContainsString('Please do not pay against ' . $order->reference, $html);
            return true;
        });
    }

    public function test_order_cancellation_while_awaiting_payment_dispatches_cancelled_mail(): void
    {
        Mail::fake();

        $order = $this->createTestOrder('buyer@example.com');

        OrderCancellationOperation::execute($order, 'customer', null, 'Ordered wrong specifications');

        $notification = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_ORDER_CANCELLED)
            ->first();

        $this->assertNotNull($notification);

        (new SendOrderNotificationJob($notification->id))->handle();

        Mail::assertSent(OrderCancelledMailable::class, function ($mail) use ($order) {
            $html = $mail->render();
            $this->assertStringContainsString($order->reference, $html);
            $this->assertStringContainsString('Order cancelled', $html);
            $this->assertStringContainsString('Ordered wrong specifications', $html);
            return true;
        });
    }

    public function test_cancellation_request_during_verification_pending_dispatches_request_mail(): void
    {
        Mail::fake();

        $order = $this->createTestOrder('buyer@example.com');
        $order->payment_status = Order::PAYMENT_VERIFICATION_PENDING;
        $order->evidence_review_status = Order::EVIDENCE_PENDING;
        $order->save();

        OrderCancellationOperation::execute($order, 'customer', null, 'Please cancel and refund if money arrived');

        $notification = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_CANCELLATION_REQUESTED)
            ->first();

        $this->assertNotNull($notification);

        (new SendOrderNotificationJob($notification->id))->handle();

        Mail::assertSent(CancellationRequestedMailable::class, function ($mail) use ($order) {
            $html = $mail->render();
            $this->assertStringContainsString($order->reference, $html);
            $this->assertStringContainsString('Cancellation request received', $html);
            $this->assertStringContainsString('Please cancel and refund if money arrived', $html);
            return true;
        });
    }

    // =========================================================================
    // 3. Invariant & Safety Tests
    // =========================================================================

    public function test_idempotency_prevents_duplicate_notifications(): void
    {
        $order = $this->createTestOrder('buyer@example.com');

        $notifService = app(OrderNotificationService::class);

        // Fire placed notification multiple times
        $notif1 = $notifService->notifyOrderPlaced($order);
        $notif2 = $notifService->notifyOrderPlaced($order);
        $notif3 = $notifService->notifyOrderPlaced($order);

        $this->assertEquals($notif1->id, $notif2->id);
        $this->assertEquals($notif1->id, $notif3->id);

        $count = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_ORDER_PLACED)
            ->count();

        $this->assertEquals(1, $count);
    }

    public function test_transaction_rollback_prevents_notification_dispatch(): void
    {
        $order = $this->createTestOrder('buyer@example.com');

        Mail::fake();

        try {
            DB::transaction(function () use ($order) {
                app(OrderNotificationService::class)->notifyOrderExpired($order);
                throw new \RuntimeException('Simulated transaction failure');
            });
        } catch (\RuntimeException) {
            // expected
        }

        $count = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_ORDER_EXPIRED)
            ->count();

        $this->assertEquals(0, $count);
        Mail::assertNothingSent();
    }

    public function test_plain_text_fallbacks_rendered_for_all_mailables(): void
    {
        $order = $this->createTestOrder('buyer@example.com');

        $mailables = [
            new OrderPlacedMailable($order),
            new PaymentVerifiedMailable($order),
            new PaymentEvidenceRejectedMailable($order, 'amount_mismatch'),
            new OrderExpiredMailable($order),
            new OrderCancelledMailable($order),
            new CancellationRequestedMailable($order),
            new PaymentEvidenceSubmittedStaffMailable($order),
        ];

        foreach ($mailables as $mailable) {
            $content = $mailable->content();
            $textView = $content->text;

            $renderedText = view($textView, $content->with)->render();

            $this->assertNotEmpty($renderedText);
            $this->assertStringContainsString($order->reference, $renderedText);
            $this->assertStringContainsString('ASATECHUB', $renderedText);
            // Ensure no raw HTML tags leaked into plaintext fallback
            $this->assertStringNotContainsString('<html>', $renderedText);
            $this->assertStringNotContainsString('<div>', $renderedText);
            $this->assertStringNotContainsString('<p>', $renderedText);
        }
    }

    // =========================================================================
    // 4. Outbox Durability, Recovery, Retries, and Guest Security Hardening
    // =========================================================================

    public function test_pending_notification_recovered_by_recovery_command(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $order = $this->createTestOrder('recovery@example.com');

        $notification = OrderNotification::where('order_id', $order->id)->firstOrFail();
        $notification->status = OrderNotification::STATUS_PENDING;
        $notification->created_at = now()->subMinutes(10);
        $notification->save();

        $this->artisan('orders:recover-notifications', ['--stale' => 5])
            ->assertExitCode(0);

        $notification->refresh();
        $this->assertEquals(OrderNotification::STATUS_QUEUED, $notification->status);
        \Illuminate\Support\Facades\Queue::assertPushed(SendOrderNotificationJob::class);
    }

    public function test_concurrent_recovery_attempts_avoid_duplicate_claims(): void
    {
        $order = $this->createTestOrder('concurrent@example.com');

        \Illuminate\Support\Facades\Queue::fake();

        $notification = OrderNotification::where('order_id', $order->id)->firstOrFail();
        // Active lease under 10 minutes
        $notification->status = OrderNotification::STATUS_PROCESSING;
        $notification->claimed_at = now()->subMinutes(2);
        $notification->claimed_by = 'worker-node-1:1234';
        $notification->save();

        $this->artisan('orders:recover-notifications', ['--stale' => 5])
            ->assertExitCode(0);

        $notification->refresh();
        // Should remain untouched because worker lease is still active
        $this->assertEquals(OrderNotification::STATUS_PROCESSING, $notification->status);
        $this->assertEquals('worker-node-1:1234', $notification->claimed_by);
        \Illuminate\Support\Facades\Queue::assertNotPushed(SendOrderNotificationJob::class);
    }

    public function test_worker_crash_with_expired_lease_is_recovered(): void
    {
        $order = $this->createTestOrder('crashed@example.com');

        \Illuminate\Support\Facades\Queue::fake();

        $notification = OrderNotification::where('order_id', $order->id)->firstOrFail();
        // Abandoned lease > 10 minutes
        $notification->status = OrderNotification::STATUS_PROCESSING;
        $notification->claimed_at = now()->subMinutes(15);
        $notification->claimed_by = 'crashed-worker:9999';
        $notification->save();

        $this->artisan('orders:recover-notifications', ['--stale' => 5])
            ->assertExitCode(0);

        $notification->refresh();
        // Requeued cleanly with cleared worker lease
        $this->assertEquals(OrderNotification::STATUS_QUEUED, $notification->status);
        $this->assertNull($notification->claimed_at);
        $this->assertNull($notification->claimed_by);
        \Illuminate\Support\Facades\Queue::assertPushed(SendOrderNotificationJob::class);
    }

    public function test_retryable_mail_error_records_failed_retryable_without_exhausting_budget(): void
    {
        $order = $this->createTestOrder('retryable@example.com');
        $notification = OrderNotification::where('order_id', $order->id)->firstOrFail();
        $notification->status = OrderNotification::STATUS_QUEUED;
        $notification->sent_at = null;
        $notification->attempts = 0;
        $notification->save();

        $mailerMock = \Mockery::mock();
        $mailerMock->shouldReceive('send')->andThrow(new \RuntimeException('Connection to mail host timed out'));
        Mail::shouldReceive('to')->andReturn($mailerMock);

        $job = new SendOrderNotificationJob($notification->id);

        $thrown = false;
        try {
            $job->handle();
        } catch (\RuntimeException) {
            $thrown = true;
        }
        $this->assertTrue($thrown, 'Expected RuntimeException was not thrown');

        $notification->refresh();
        $this->assertEquals(1, $notification->attempts);
        $this->assertEquals(OrderNotification::STATUS_FAILED_RETRYABLE, $notification->status);
        $this->assertStringContainsString('Connection to mail host timed out', $notification->last_error);

        \Mockery::close();
    }

    public function test_terminal_mail_failure_recorded_when_retries_exhausted(): void
    {
        $order = $this->createTestOrder('terminal@example.com');
        $notification = OrderNotification::where('order_id', $order->id)->firstOrFail();
        $notification->status = OrderNotification::STATUS_QUEUED;
        $notification->sent_at = null;
        $notification->attempts = 2; // Next failure will hit MAX_RETRIES (3)
        $notification->save();

        $mailerMock = \Mockery::mock();
        $mailerMock->shouldReceive('send')->andThrow(new \RuntimeException('Permanent transport rejection'));
        Mail::shouldReceive('to')->andReturn($mailerMock);

        $job = new SendOrderNotificationJob($notification->id);

        $thrown = false;
        try {
            $job->handle();
        } catch (\RuntimeException) {
            $thrown = true;
        }
        $this->assertTrue($thrown, 'Expected RuntimeException was not thrown');

        $notification->refresh();
        $this->assertEquals(3, $notification->attempts);
        $this->assertEquals(OrderNotification::STATUS_FAILED_TERMINAL, $notification->status);

        \Mockery::close();
    }

    public function test_paid_order_remains_paid_despite_email_failure(): void
    {
        $order = $this->createTestOrder('paidfail@example.com');
        $order->payment_status = Order::PAYMENT_VERIFICATION_PENDING;
        $order->evidence_review_status = Order::EVIDENCE_PENDING;
        $order->save();

        PaymentEvidence::create([
            'order_id' => $order->id,
            'transfer_reference' => 'TX-TEST-FAIL-MAIL',
            'amount_declared_kobo' => $order->total_amount_kobo,
            'is_latest' => true,
        ]);

        $verificationService = app(PaymentVerificationService::class);
        $verifiedOrder = $verificationService->verifyPayment($order->id, [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '3099999999',
            'bank_transaction_id' => 'BNK-VERIFIED-9911',
            'verified_amount_kobo' => $order->total_amount_kobo,
        ], $this->ownerUser);

        $this->assertEquals(Order::PAYMENT_PAID, $verifiedOrder->payment_status);

        // Simulate failing email worker
        $notification = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_PAYMENT_VERIFIED)
            ->firstOrFail();

        $mailerMock = \Mockery::mock();
        $mailerMock->shouldReceive('send')->andThrow(new \RuntimeException('Mail provider 500 error'));
        Mail::shouldReceive('to')->andReturn($mailerMock);

        $job = new SendOrderNotificationJob($notification->id);
        try {
            $job->handle();
        } catch (\RuntimeException) {
            // expected
        }

        // Critical Financial Invariant: Order status must remain Paid!
        $order->refresh();
        $this->assertEquals(Order::PAYMENT_PAID, $order->payment_status);
        $this->assertEquals(Order::STOCK_RESERVED, $order->stock_reservation_status);

        \Mockery::close();
    }

    public function test_repeat_payment_verification_does_not_create_extra_paid_notices(): void
    {
        $order = $this->createTestOrder('repeatverify@example.com');
        $order->payment_status = Order::PAYMENT_VERIFICATION_PENDING;
        $order->evidence_review_status = Order::EVIDENCE_PENDING;
        $order->save();

        PaymentEvidence::create([
            'order_id' => $order->id,
            'transfer_reference' => 'TX-REPEAT-001',
            'amount_declared_kobo' => $order->total_amount_kobo,
            'is_latest' => true,
        ]);

        $verificationService = app(PaymentVerificationService::class);
        $data = [
            'staff_attestation' => true,
            'receiving_bank_name' => 'First Bank of Nigeria',
            'receiving_account_number' => '3099999999',
            'bank_transaction_id' => 'BNK-REPEAT-001',
            'verified_amount_kobo' => $order->total_amount_kobo,
        ];

        $verificationService->verifyPayment($order->id, $data, $this->ownerUser);
        // Idempotent second call returns already paid order
        $verificationService->verifyPayment($order->id, $data, $this->ownerUser);

        $count = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_PAYMENT_VERIFIED)
            ->count();

        $this->assertEquals(1, $count);
    }

    public function test_repeat_expiry_does_not_create_extra_expiry_notices(): void
    {
        $order = $this->createTestOrder('repeatexpire@example.com');

        OrderExpiryOperation::execute($order->id, 'system');
        OrderExpiryOperation::execute($order->id, 'system');

        $count = OrderNotification::where('order_id', $order->id)
            ->where('notification_type', OrderNotification::TYPE_ORDER_EXPIRED)
            ->count();

        $this->assertEquals(1, $count);
    }

    public function test_notification_history_cannot_be_deleted(): void
    {
        $order = $this->createTestOrder('nodelete@example.com');
        $notification = OrderNotification::where('order_id', $order->id)->firstOrFail();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Notification outbox records are permanent audit evidence and cannot be deleted.');

        $notification->delete();
    }

    public function test_guest_tracking_via_signed_url_succeeds_without_cookie(): void
    {
        $order = $this->createTestOrder('signedguest@example.com');

        $signedUrl = \Illuminate\Support\Facades\URL::signedRoute('orders.show', [
            'reference' => $order->reference,
        ]);

        // Access without cookie
        $response = $this->get($signedUrl);
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Storefront/OrderDetail')
            ->where('order.reference', $order->reference)
        );
    }

    public function test_guest_tracking_without_signed_url_or_cookie_aborts_403(): void
    {
        $order = $this->createTestOrder('unsignedguest@example.com');

        // Unsigned direct request without cookie
        $response = $this->get("/orders/{$order->reference}");
        $response->assertStatus(403);
    }

    public function test_customer_controlled_content_is_escaped_and_sanitized(): void
    {
        $dangerousName = "Musa <script>alert('xss')</script> Bello\r\nBcc: hacker@example.com";
        $service = app(CheckoutService::class);
        $result = $service->placeOrder([
            'customer_name' => $dangerousName,
            'customer_email' => 'musa.security@example.com',
            'customer_phone' => '08099887766',
            'fulfilment_type' => 'delivery',
            'delivery_address' => 'Secret Lane',
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna',
            'items' => [
                ['product_id' => $this->laptop->id, 'quantity' => 1],
            ],
        ]);

        $mailable = new OrderPlacedMailable($result->order);
        $html = $mailable->render();

        // Must not contain raw script tag
        $this->assertStringNotContainsString('<script>alert', $html);
        // Must strip newlines from customer name in envelope/headers
        $content = $mailable->content();
        $this->assertStringNotContainsString("\r", $content->with['customerName']);
        $this->assertStringNotContainsString("\n", $content->with['customerName']);
    }

    public function test_error_sanitization_redacts_bank_account_and_guest_tokens(): void
    {
        $order = $this->createTestOrder('redact@example.com');
        $notification = OrderNotification::where('order_id', $order->id)->firstOrFail();
        $notification->status = OrderNotification::STATUS_QUEUED;
        $notification->sent_at = null;
        $notification->save();

        $sensitiveError = "Failed sending to bank account 3099999999 with guest token abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789 in connection";

        $mailerMock = \Mockery::mock();
        $mailerMock->shouldReceive('send')->andThrow(new \RuntimeException($sensitiveError));
        Mail::shouldReceive('to')->andReturn($mailerMock);

        $job = new SendOrderNotificationJob($notification->id);

        $thrown = false;
        try {
            $job->handle();
        } catch (\RuntimeException) {
            $thrown = true;
        }
        $this->assertTrue($thrown, 'Expected RuntimeException was not thrown');

        $notification->refresh();
        $this->assertNotNull($notification->last_error);
        $this->assertStringNotContainsString('3099999999', $notification->last_error);
        $this->assertStringContainsString('••••••••••', $notification->last_error);
        $this->assertStringNotContainsString('abcdef0123456789abcdef0123456789abcdef0123456789abcdef0123456789', $notification->last_error);
        $this->assertStringContainsString('[REDACTED_TOKEN]', $notification->last_error);

        \Mockery::close();
    }
}

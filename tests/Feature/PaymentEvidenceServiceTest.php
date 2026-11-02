<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\User;
use App\Services\PaymentEvidenceService;
use App\Support\GuestTokenManager;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PaymentEvidenceServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected PaymentEvidenceService $evidenceService;
    protected User $customer;
    protected User $otherCustomer;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->evidenceService = app(PaymentEvidenceService::class);

        Storage::fake('private');

        $this->customer = User::where('email', 'customer@asatechub.local')->firstOrFail();

        $this->otherCustomer = User::create([
            'role_id' => null,
            'name' => 'Other Customer',
            'email' => 'other@asatechub.local',
            'password' => bcrypt('Password123!'),
            'is_active' => true,
        ]);

        $category = Category::where('slug', 'laptops')->firstOrFail();
        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Evidence Laptop',
            'slug' => 'evidence-laptop',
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

    public function test_guest_with_valid_token_submits_evidence(): void
    {
        $tokenData = GuestTokenManager::generateToken();

        $order = Order::create([
            'reference' => 'ASH-2026-0300',
            'guest_token_hash' => $tokenData['hash'],
            'customer_name' => 'Guest Evidencer',
            'customer_email' => 'guest@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'evidence_review_status' => Order::EVIDENCE_NONE,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->addHours(24),
        ]);

        $file = UploadedFile::fake()->image('transfer_receipt.jpg', 600, 800)->size(1500); // 1.5MB

        $evidence = $this->evidenceService->submitEvidence($order->id, [
            'transfer_reference' => 'STANBIC/TRANSFER/987654',
            'amount_declared_kobo' => 50000000,
            'raw_guest_token' => $tokenData['token'],
        ], $file);

        $this->assertNotNull($evidence);
        $this->assertSame('STANBIC/TRANSFER/987654', $evidence->transfer_reference);
        $this->assertTrue($evidence->is_latest);

        // Verify file stored in private disk
        Storage::disk('private')->assertExists($evidence->receipt_file_path);

        $order->refresh();

        // HARD INVARIANT: Status transitions to Verification Pending, NEVER Paid!
        $this->assertSame(Order::PAYMENT_VERIFICATION_PENDING, $order->payment_status);
        $this->assertSame(Order::EVIDENCE_PENDING, $order->evidence_review_status);
        $this->assertNotSame(Order::PAYMENT_PAID, $order->payment_status);
    }

    public function test_guest_without_token_is_rejected(): void
    {
        $tokenData = GuestTokenManager::generateToken();

        $order = Order::create([
            'reference' => 'ASH-2026-0301',
            'guest_token_hash' => $tokenData['hash'],
            'customer_name' => 'Guest Evidencer',
            'customer_email' => 'guest@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'expires_at' => now()->addHours(24),
        ]);

        $this->expectException(AuthorizationException::class);
        $this->evidenceService->submitEvidence($order->id, [
            'transfer_reference' => 'REF123',
            'amount_declared_kobo' => 50000000,
            'raw_guest_token' => null, // Missing token
        ]);
    }

    public function test_customer_cannot_submit_evidence_for_another_user_order(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0302',
            'user_id' => $this->customer->id,
            'customer_name' => 'Owner Customer',
            'customer_email' => 'owner@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'expires_at' => now()->addHours(24),
        ]);

        // Acting as other customer
        $this->actingAs($this->otherCustomer);

        $this->expectException(AuthorizationException::class);
        $this->evidenceService->submitEvidence($order->id, [
            'transfer_reference' => 'TAMPER_REF',
            'amount_declared_kobo' => 50000000,
        ]);
    }

    public function test_rejects_file_exceeding_provisional_5mb_limit(): void
    {
        $tokenData = GuestTokenManager::generateToken();
        $order = Order::create([
            'reference' => 'ASH-2026-0303',
            'guest_token_hash' => $tokenData['hash'],
            'customer_name' => 'Oversized Uploader',
            'customer_email' => 'over@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'expires_at' => now()->addHours(24),
        ]);

        $oversizedFile = UploadedFile::fake()->create('huge_receipt.pdf', 6000); // 6MB > 5MB

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('Receipt file exceeds the provisional 5MB technical limit.');

        $this->evidenceService->submitEvidence($order->id, [
            'transfer_reference' => 'REF123',
            'amount_declared_kobo' => 50000000,
            'raw_guest_token' => $tokenData['token'],
        ], $oversizedFile);
    }

    public function test_late_evidence_auto_expires_order_and_releases_stock(): void
    {
        $tokenData = GuestTokenManager::generateToken();
        $order = Order::create([
            'reference' => 'ASH-2026-0304',
            'guest_token_hash' => $tokenData['hash'],
            'customer_name' => 'Late Customer',
            'customer_email' => 'late@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 50000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 50000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->subMinutes(5), // 5 minutes overdue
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

        try {
            $this->evidenceService->submitEvidence($order->id, [
                'transfer_reference' => 'LATE_REF_999',
                'amount_declared_kobo' => 50000000,
                'raw_guest_token' => $tokenData['token'],
            ]);
            $this->fail('Expected ValidationException for late evidence.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('The 24-hour payment deadline has expired', $e->errors()['evidence'][0]);
        }

        // Must be permanently expired and reserved inventory released!
        $order->refresh();
        $this->assertSame(Order::PAYMENT_EXPIRED, $order->payment_status);
        $this->assertSame(Order::STOCK_RELEASED, $order->stock_reservation_status);
    }
}

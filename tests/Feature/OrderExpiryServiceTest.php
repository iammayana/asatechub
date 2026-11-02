<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\OrderExpiryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class OrderExpiryServiceTest extends TestCase
{
    use DatabaseTransactions;

    protected OrderExpiryService $expiryService;
    protected Product $product;
    protected Inventory $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->expiryService = app(OrderExpiryService::class);

        $category = Category::where('slug', 'laptops')->firstOrFail();

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Expiry Laptop',
            'slug' => 'expiry-laptop',
            'brand' => 'Lenovo',
            'spec_summary' => '16GB RAM',
            'specifications' => [],
            'base_price_kobo' => 30000000,
            'is_published' => true,
        ]);

        $this->inventory = Inventory::create([
            'product_id' => $this->product->id,
            'on_hand' => 10,
            'reserved' => 4,
        ]);
    }

    public function test_expires_overdue_awaiting_payment_order_and_releases_stock(): void
    {
        $order = Order::create([
            'reference' => 'ASH-2026-0200',
            'customer_name' => 'Overdue Customer',
            'customer_email' => 'overdue@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 60000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 60000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->subMinute(), // overdue
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'product_spec_summary' => $this->product->spec_summary,
            'unit_price_kobo' => 30000000,
            'quantity' => 2,
            'line_total_kobo' => 60000000,
        ]);

        $count = $this->expiryService->expireOverdueOrders();
        $this->assertSame(1, $count);

        $order->refresh();
        $this->inventory->refresh();

        $this->assertSame(Order::PAYMENT_EXPIRED, $order->payment_status);
        $this->assertSame(Order::STOCK_RELEASED, $order->stock_reservation_status);
        $this->assertSame(2, $this->inventory->reserved); // 4 - 2 = 2
        $this->assertSame(8, $this->inventory->available); // 10 - 2 = 8

        // Repeated run is idempotent
        $countSecond = $this->expiryService->expireOverdueOrders();
        $this->assertSame(0, $countSecond);
    }

    public function test_never_expires_paid_orders(): void
    {
        $paidOrder = Order::create([
            'reference' => 'ASH-2026-0201',
            'customer_name' => 'Paid Customer',
            'customer_email' => 'paid@example.com',
            'customer_phone' => '08022334455',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 30000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 30000000,
            'payment_status' => Order::PAYMENT_PAID,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->subHours(2), // past deadline, but Paid
        ]);

        $this->expiryService->expireOverdueOrders();

        $paidOrder->refresh();
        $this->assertSame(Order::PAYMENT_PAID, $paidOrder->payment_status);
    }

    public function test_never_blindly_expires_orders_under_verification_pending(): void
    {
        $pendingOrder = Order::create([
            'reference' => 'ASH-2026-0202',
            'customer_name' => 'Review Customer',
            'customer_email' => 'review@example.com',
            'customer_phone' => '08033445566',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 30000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 30000000,
            'payment_status' => Order::PAYMENT_VERIFICATION_PENDING,
            'evidence_review_status' => Order::EVIDENCE_PENDING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->subHour(), // Submitted evidence before expiry, but clock passed 24h
        ]);

        $this->expiryService->expireOverdueOrders();

        $pendingOrder->refresh();
        // MUST NOT be expired! Evidence is under active review by staff
        $this->assertSame(Order::PAYMENT_VERIFICATION_PENDING, $pendingOrder->payment_status);
        $this->assertSame(Order::STOCK_RESERVED, $pendingOrder->stock_reservation_status);
    }

    public function test_artisan_command_expires_unpaid_orders(): void
    {
        Order::create([
            'reference' => 'ASH-2026-0203',
            'customer_name' => 'Artisan Customer',
            'customer_email' => 'artisan@example.com',
            'customer_phone' => '08044556677',
            'fulfilment_type' => 'collection',
            'subtotal_kobo' => 30000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 30000000,
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'expires_at' => now()->subMinutes(10),
        ]);

        $this->artisan('orders:expire-unpaid')
            ->expectsOutputToContain('Checking for overdue awaiting-payment orders')
            ->expectsOutputToContain('Successfully expired 1 overdue order(s)')
            ->assertSuccessful();
    }
}

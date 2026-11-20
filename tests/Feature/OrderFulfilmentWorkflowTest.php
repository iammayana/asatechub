<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class OrderFulfilmentWorkflowTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Product $product;
    protected Inventory $inventory;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'auth.collection_code_secrets' => [
                1 => 'synthetic-test-collection-secret-key-64-characters-long-entropy-test',
            ],
            'auth.current_collection_key_version' => 1,
        ]);

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales', 'description' => 'Sales']);
        $techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician', 'description' => 'Technician']);

        $this->owner = User::factory()->create(['role_id' => $ownerRole->id, 'is_active' => true]);
        $this->sales = User::factory()->create(['role_id' => $salesRole->id, 'is_active' => true]);
        $this->technician = User::factory()->create(['role_id' => $techRole->id, 'is_active' => true]);
        $this->customer = User::factory()->create(['role_id' => null, 'is_active' => true]);

        $category = Category::firstOrCreate(
            ['slug' => 'laptops-test'],
            ['name' => 'Laptops Test', 'is_active' => true]
        );

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'ThinkPad T480 Test',
            'slug' => 'thinkpad-t480-test-' . uniqid(),
            'sku' => 'TP-T480-' . rand(100, 999),
            'brand' => 'Lenovo',
            'model' => 'T480',
            'condition' => 'brand_new',
            'spec_summary' => '16GB RAM / 512GB SSD',
            'specifications' => [],
            'base_price_kobo' => 35000000,
            'cost_price_kobo' => 28000000,
            'is_published' => true,
        ]);

        $this->inventory = Inventory::create([
            'product_id' => $this->product->id,
            'on_hand' => 10,
            'reserved' => 2,
            'movement_version' => 1,
        ]);
    }

    protected function createOrder(array $attributes = []): Order
    {
        return Order::create(array_merge([
            'reference' => 'ASH-2026-' . rand(1000, 9999),
            'user_id' => $this->customer->id,
            'customer_name' => 'Test Customer',
            'customer_email' => 'customer@example.com',
            'customer_phone' => '08012345678',
            'fulfilment_type' => 'delivery',
            'delivery_address' => '12 Independence Way, Kaduna',
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna',
            'subtotal_kobo' => 70000000,
            'delivery_fee_kobo' => 250000,
            'total_amount_kobo' => 72500000,
            'payment_status' => Order::PAYMENT_PAID,
            'fulfilment_status' => Order::FULFILMENT_PROCESSING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'paid_at' => now(),
            'expires_at' => now()->addDay(),
        ], $attributes));
    }

    public function test_only_paid_orders_appear_in_fulfilment_queue(): void
    {
        $unpaidOrder = $this->createOrder([
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
            'paid_at' => null,
        ]);

        $paidOrder = $this->createOrder([
            'payment_status' => Order::PAYMENT_PAID,
            'fulfilment_status' => Order::FULFILMENT_PROCESSING,
            'paid_at' => now(),
        ]);

        $response = $this->actingAs($this->sales)->get(route('admin.fulfilment.index'));

        $response->assertOk();
        $response->assertSee($paidOrder->reference);
        $response->assertDontSee($unpaidOrder->reference);
    }

    public function test_role_based_access_control_technician_and_customer_forbidden(): void
    {
        $order = $this->createOrder();

        // Technician gets 403
        $this->actingAs($this->technician)
            ->get(route('admin.fulfilment.index'))
            ->assertForbidden();

        $this->actingAs($this->technician)
            ->get(route('admin.fulfilment.show', $order->reference))
            ->assertForbidden();

        // Customer gets 403
        $this->actingAs($this->customer)
            ->get(route('admin.fulfilment.index'))
            ->assertForbidden();

        // Sales and Owner have access
        $this->actingAs($this->sales)
            ->get(route('admin.fulfilment.index'))
            ->assertOk();

        $this->actingAs($this->owner)
            ->get(route('admin.fulfilment.index'))
            ->assertOk();
    }

    public function test_picking_and_packing_lifecycle_enforces_quantity_invariants(): void
    {
        $order = $this->createOrder();

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'product_spec_summary' => '16GB RAM / 512GB SSD',
            'unit_price_kobo' => 35000000,
            'quantity' => 2,
            'picked_quantity' => 0,
            'line_total_kobo' => 70000000,
        ]);

        // 1. Start picking
        $this->actingAs($this->sales)
            ->post(route('admin.fulfilment.start-picking', $order->reference))
            ->assertRedirect(route('admin.fulfilment.show', $order->reference));

        $order->refresh();
        $this->assertSame(Order::FULFILMENT_PICKING, $order->fulfilment_status);

        // 2. Cannot pack before picking is complete
        $this->actingAs($this->sales)
            ->post(route('admin.fulfilment.pack', $order->reference));

        $order->refresh();
        $this->assertSame(Order::FULFILMENT_PICKING, $order->fulfilment_status);

        // 3. Record partial pick (1 of 2)
        $this->actingAs($this->sales)
            ->postJson(route('admin.fulfilment.record-pick', $order->reference), [
                'item_id' => $item->id,
                'picked_quantity' => 1,
            ])
            ->assertOk()
            ->assertJson(['is_fully_picked' => false]);

        $item->refresh();
        $this->assertSame(1, $item->picked_quantity);

        // 4. Over-picking is rejected
        $this->actingAs($this->sales)
            ->postJson(route('admin.fulfilment.record-pick', $order->reference), [
                'item_id' => $item->id,
                'picked_quantity' => 5, // exceeds quantity 2
            ]);

        $item->refresh();
        $this->assertSame(1, $item->picked_quantity);

        // 5. Complete pick (2 of 2)
        $this->actingAs($this->sales)
            ->postJson(route('admin.fulfilment.record-pick', $order->reference), [
                'item_id' => $item->id,
                'picked_quantity' => 2,
            ])
            ->assertOk()
            ->assertJson(['is_fully_picked' => true]);

        // 6. Now packing succeeds
        $this->actingAs($this->sales)
            ->post(route('admin.fulfilment.pack', $order->reference))
            ->assertRedirect(route('admin.fulfilment.show', $order->reference));

        $order->refresh();
        $this->assertSame(Order::FULFILMENT_PACKED, $order->fulfilment_status);
    }

    public function test_delivery_dispatch_deducts_stock_and_records_inventory_movements(): void
    {
        $order = $this->createOrder([
            'fulfilment_type' => 'delivery',
            'fulfilment_status' => Order::FULFILMENT_PACKED,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'product_spec_summary' => '16GB RAM / 512GB SSD',
            'unit_price_kobo' => 35000000,
            'quantity' => 2,
            'picked_quantity' => 2,
            'line_total_kobo' => 70000000,
        ]);

        $initialOnHand = $this->inventory->on_hand; // 10
        $initialReserved = $this->inventory->reserved; // 2

        $this->actingAs($this->sales)
            ->post(route('admin.fulfilment.dispatch', $order->reference), [
                'courier_name' => 'Speedaf Logistics',
                'courier_tracking_reference' => 'SPD-KD-99881',
            ])
            ->assertRedirect(route('admin.fulfilment.show', $order->reference));

        $order->refresh();
        $this->inventory->refresh();

        $this->assertSame(Order::FULFILMENT_SHIPPED, $order->fulfilment_status);
        $this->assertSame(Order::STOCK_DEDUCTED, $order->stock_reservation_status);
        $this->assertSame('Speedaf Logistics', $order->courier_name);
        $this->assertSame('SPD-KD-99881', $order->courier_tracking_reference);
        $this->assertNotNull($order->dispatched_at);

        // Verify inventory deducted
        $this->assertSame($initialOnHand - 2, $this->inventory->on_hand);
        $this->assertSame($initialReserved - 2, $this->inventory->reserved);

        // Verify InventoryMovement created
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $this->product->id,
            'movement_type' => 'physical',
            'reason' => 'order_fulfilled',
            'delta_on_hand' => -2,
            'delta_reserved' => -2,
            'reference_id' => $order->reference,
        ]);
    }
}

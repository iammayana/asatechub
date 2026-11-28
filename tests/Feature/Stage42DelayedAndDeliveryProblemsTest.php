<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\DeliveryProblem;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderCollectionCode;
use App\Models\OrderItem;
use App\Models\OrderNotification;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\OrderCollectionCodeService;
use App\Services\OrderFulfilmentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class Stage42DelayedAndDeliveryProblemsTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected User $otherCustomer;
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
        $this->otherCustomer = User::factory()->create(['role_id' => null, 'is_active' => true]);

        $category = Category::firstOrCreate(
            ['slug' => 'laptops-stage42-test'],
            ['name' => 'Laptops Stage 4.2 Test', 'is_active' => true]
        );

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Latitude 5420 Test',
            'slug' => 'latitude-5420-' . uniqid(),
            'sku' => 'DL-5420-' . rand(1000, 9999),
            'brand' => 'Dell',
            'model' => 'Latitude 5420',
            'condition' => 'brand_new',
            'spec_summary' => '16GB RAM / 512GB SSD',
            'specifications' => [],
            'base_price_kobo' => 42000000,
            'cost_price_kobo' => 33000000,
            'is_published' => true,
        ]);

        $this->inventory = Inventory::create([
            'product_id' => $this->product->id,
            'on_hand' => 10,
            'reserved' => 2,
            'movement_version' => 1,
        ]);
    }

    protected function createPaidOrder(array $overrides = []): array
    {
        $order = Order::create(array_merge([
            'reference' => 'ASH-2026-' . rand(20000, 99999),
            'user_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'customer_email' => $this->customer->email,
            'customer_phone' => '08030000000',
            'fulfilment_type' => 'delivery',
            'delivery_address' => '14 Ahmadu Bello Way',
            'delivery_city' => 'Kaduna',
            'delivery_state' => 'Kaduna State',
            'subtotal_kobo' => 84000000,
            'delivery_fee_kobo' => 500000,
            'total_amount_kobo' => 84500000,
            'payment_status' => Order::PAYMENT_PAID,
            'evidence_review_status' => Order::EVIDENCE_APPROVED,
            'fulfilment_status' => Order::FULFILMENT_SHIPPED,
            'stock_reservation_status' => Order::STOCK_DEDUCTED,
            'fulfilment_cycle' => 'initial',
            'paid_at' => now()->subHours(6),
            'dispatched_at' => now()->subHours(2),
            'courier_name' => 'In-House Kaduna Dispatch',
            'expires_at' => now()->addDay(),
        ], $overrides));

        $item = OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'product_spec_summary' => $this->product->spec_summary,
            'unit_price_kobo' => 42000000,
            'quantity' => 2,
            'picked_quantity' => 2,
            'line_total_kobo' => 84000000,
        ]);

        return [$order, $item];
    }

    public function test_sales_can_mark_order_delayed_preserving_status_and_hiding_internal_notes_from_customer(): void
    {
        [$order] = $this->createPaidOrder();
        $newEta = now('Africa/Lagos')->addDays(2)->format('Y-m-d');

        $response = $this->actingAs($this->sales)->post("/admin/fulfilment/{$order->reference}/delay", [
            'delay_reason' => 'courier_transport',
            'delay_new_eta' => $newEta,
            'delay_customer_message' => 'Courier vehicle experienced a flat tire outside Zaria; revised delivery tomorrow.',
            'internal_note' => 'SECRET_COURIER_PHONE_08099999999',
        ]);

        $response->assertRedirect("/admin/fulfilment/{$order->reference}");

        $order->refresh();
        $this->assertTrue($order->is_delayed);
        $this->assertSame(Order::FULFILMENT_SHIPPED, $order->fulfilment_status);
        $this->assertSame('courier_transport', $order->delay_reason);
        $this->assertNotNull($order->delay_new_eta);

        $history = OrderStatusHistory::where('order_id', $order->id)
            ->where('status_type', 'delay')
            ->latest('id')
            ->first();
        $this->assertNotNull($history);
        $this->assertSame('courier_transport', $history->delay_reason);
        $this->assertStringContainsString('SECRET_COURIER_PHONE_08099999999', (string) $history->internal_note);

        // Customer order tracking view must show delay info, NEVER internal notes
        $customerRes = $this->actingAs($this->customer)->get("/orders/{$order->reference}");
        $customerRes->assertOk();
        $customerContent = $customerRes->getContent();
        $this->assertStringContainsString('Courier vehicle experienced a flat tire outside Zaria', $customerContent);
        $this->assertStringNotContainsString('SECRET_COURIER_PHONE_08099999999', $customerContent);

        // Notification outbox created for customer
        $this->assertDatabaseHas('order_notifications', [
            'order_id' => $order->id,
            'notification_type' => OrderNotification::TYPE_ORDER_DELAYED,
            'recipient_role' => 'customer',
        ]);

        // Controlled resumption clears active flag while keeping delay history intact
        $resumeRes = $this->actingAs($this->sales)->post("/admin/fulfilment/{$order->reference}/delivery-updates", [
            'update_type' => 'resume_delay',
            'customer_message' => 'Replacement van dispatched; delivery resumed.',
            'internal_note' => 'Driver switched.',
        ]);
        $resumeRes->assertRedirect();
        $order->refresh();
        $this->assertFalse($order->is_delayed);
        $this->assertNotNull($order->delay_resolved_at);
        $this->assertSame(2, OrderStatusHistory::where('order_id', $order->id)->where('status_type', 'delay')->count());
    }

    public function test_delay_validation_rejects_missing_eta_or_unexplained_other_and_blocks_technician(): void
    {
        [$order] = $this->createPaidOrder();

        // Missing ETA & missing internal_note for 'other'
        $badRes = $this->actingAs($this->sales)->post("/admin/fulfilment/{$order->reference}/delay", [
            'delay_reason' => 'other',
            'delay_customer_message' => 'Temporary delay in dispatch hub.',
        ]);
        $badRes->assertSessionHasErrors(['delay_new_eta', 'internal_note']);

        // Technician strictly blocked 403
        $this->actingAs($this->technician)
            ->post("/admin/fulfilment/{$order->reference}/delay", [
                'delay_reason' => 'courier_transport',
                'delay_new_eta' => now()->addDay()->format('Y-m-d'),
                'delay_customer_message' => 'Unauthorized technician attempt.',
            ])
            ->assertForbidden();

        // Unpaid order cannot be marked Delayed
        [$unpaidOrder] = $this->createPaidOrder([
            'payment_status' => Order::PAYMENT_AWAITING_PAYMENT,
            'fulfilment_status' => Order::FULFILMENT_AWAITING_PAYMENT,
        ]);
        $this->expectException(LogicException::class);
        app(OrderFulfilmentService::class)->markDelayed($unpaidOrder, [
            'delay_reason' => 'stock_picking',
            'delay_new_eta' => now()->addDay()->format('Y-m-d'),
            'delay_customer_message' => 'Cannot delay unpaid order.',
        ], $this->sales);
    }

    public function test_customer_can_confirm_delivery_and_report_problem_with_private_evidence_while_blocking_cross_customer_and_duplicates(): void
    {
        Storage::fake('private');
        [$order, $item] = $this->createPaidOrder();

        // Sales marks order Delivered
        $this->actingAs($this->sales)->post("/admin/fulfilment/{$order->reference}/deliver", [
            'delivered_at' => now()->subMinutes(5)->format('Y-m-d H:i:s'),
            'received_by_name' => 'Amina Musa',
        ])->assertRedirect();

        $order->refresh();
        $this->assertSame(Order::FULFILMENT_DELIVERED, $order->fulfilment_status);
        $this->assertSame('Amina Musa', $order->received_by_name);

        // Customer confirms physical receipt
        $this->actingAs($this->customer)->post("/orders/{$order->reference}/confirm-delivery")->assertRedirect();
        $order->refresh();
        $this->assertNotNull($order->customer_confirmed_receipt_at);

        // Cross-customer is strictly blocked 403
        $this->actingAs($this->otherCustomer)->post("/orders/{$order->reference}/delivery-problems", [
            'problem_type' => 'wrong_item',
            'description' => 'Cross customer should be forbidden.',
        ])->assertForbidden();

        // Technician is strictly blocked 403
        $this->actingAs($this->technician)->post("/orders/{$order->reference}/delivery-problems", [
            'problem_type' => 'wrong_item',
            'description' => 'Technician should be forbidden.',
        ])->assertForbidden();

        // Valid customer problem report with private PNG file
        $file = UploadedFile::fake()->image('wrong-box.png', 400, 400);
        $submitRes = $this->actingAs($this->customer)->post("/orders/{$order->reference}/delivery-problems", [
            'problem_type' => 'wrong_item',
            'affected_order_item_id' => $item->id,
            'description' => 'Received Latitude 5320 instead of Latitude 5420 ordered.',
            'evidence_files' => [$file],
        ]);
        $submitRes->assertRedirect("/orders/{$order->reference}");

        $problem = DeliveryProblem::where('order_id', $order->id)->first();
        $this->assertNotNull($problem);
        $this->assertStringStartsWith('PRB-', $problem->reference);
        $this->assertSame(DeliveryProblem::STATUS_REPORTED, $problem->status);
        $this->assertNotEmpty($problem->evidence_paths);
        Storage::disk('private')->assertExists($problem->evidence_paths[0]['path']);

        // Staff (Owner/Sales) can download private evidence; cross-customer & Technician get 403
        $this->actingAs($this->sales)
            ->get("/admin/fulfilment/problems/{$problem->reference}/evidence/0")
            ->assertOk();
        $this->actingAs($this->otherCustomer)
            ->get("/orders/{$order->reference}/delivery-problems/{$problem->reference}/evidence/0")
            ->assertForbidden();
        $this->actingAs($this->technician)
            ->get("/admin/fulfilment/problems/{$problem->reference}/evidence/0")
            ->assertForbidden();

        // Duplicate open problem on same order is blocked
        $dupRes = $this->actingAs($this->customer)->post("/orders/{$order->reference}/delivery-problems", [
            'problem_type' => 'damaged_item',
            'description' => 'Duplicate submission while open problem is pending.',
        ]);
        $dupRes->assertSessionHasErrors(['problem']);
    }

    public function test_redelivery_triage_does_not_duplicate_stock_deduction_and_keeps_problem_history(): void
    {
        [$order, $item] = $this->createPaidOrder([
            'fulfilment_status' => Order::FULFILMENT_SHIPPED,
            'stock_reservation_status' => Order::STOCK_DEDUCTED,
        ]);

        // Initial stock already deducted before (on_hand = 10, reserved = 2 -> initial snapshot)
        $initialOnHand = $this->inventory->on_hand;
        $initialReserved = $this->inventory->reserved;
        $initialMovementCount = InventoryMovement::where('reference_id', $order->reference)->count();

        $problem = DeliveryProblem::create([
            'reference' => 'PRB-2026-90001',
            'order_id' => $order->id,
            'affected_order_item_id' => $item->id,
            'submitted_by_user_id' => $this->customer->id,
            'submitted_by_actor_type' => 'customer',
            'problem_type' => DeliveryProblem::TYPE_ORDER_NOT_RECEIVED,
            'description' => 'Courier returned package after missed delivery window.',
            'status' => DeliveryProblem::STATUS_REPORTED,
        ]);

        // Sales triages as REDELIVER
        $this->actingAs($this->sales)->post("/admin/fulfilment/problems/{$problem->reference}/triage", [
            'triage_decision' => 'redeliver',
            'customer_resolution_note' => 'We have scheduled a fresh redelivery of your order.',
            'triage_notes' => 'CONFIDENTIAL_TRIAGE_NOTE_DO_NOT_LEAK',
        ])->assertRedirect();

        $order->refresh();
        $problem->refresh();
        $this->assertSame('redelivery', $order->fulfilment_cycle);
        $this->assertSame(1, $order->redelivery_count);
        $this->assertSame(Order::FULFILMENT_PROCESSING, $order->fulfilment_status);
        $this->assertSame(DeliveryProblem::STATUS_TRIAGE_REDELIVER, $problem->status);

        // Customer view must NEVER leak internal triage_notes
        $customerView = $this->actingAs($this->customer)->get("/orders/{$order->reference}");
        $this->assertStringNotContainsString('CONFIDENTIAL_TRIAGE_NOTE_DO_NOT_LEAK', $customerView->getContent());

        // Warehouse executes redelivery flow: pick -> pack -> ready -> dispatch -> deliver
        $this->actingAs($this->sales)->post("/admin/fulfilment/{$order->reference}/start-picking")->assertRedirect();
        $this->actingAs($this->sales)->post("/admin/fulfilment/{$order->reference}/record-pick", [
            'item_id' => $item->id,
            'picked_quantity' => $item->quantity,
        ])->assertOk();
        $this->actingAs($this->sales)->post("/admin/fulfilment/{$order->reference}/pack")->assertRedirect();
        $this->actingAs($this->sales)->post("/admin/fulfilment/{$order->reference}/mark-ready")->assertRedirect();
        $this->actingAs($this->sales)->post("/admin/fulfilment/{$order->reference}/dispatch", [
            'courier_name' => 'In-House Redelivery Rider',
            'promised_eta' => now('Africa/Lagos')->addDay()->format('Y-m-d'),
        ])->assertRedirect();

        $this->inventory->refresh();
        // CRITICAL INVARIANT: zero duplicate physical deduction!
        $this->assertSame($initialOnHand, $this->inventory->on_hand);
        $this->assertSame($initialReserved, $this->inventory->reserved);
        $this->assertSame($initialMovementCount, InventoryMovement::where('reference_id', $order->reference)->count());
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'order.redelivered_without_duplicate_deduction',
        ]);

        // Completing redelivery resolves problem while permanently retaining problem history
        $this->actingAs($this->sales)->post("/admin/fulfilment/{$order->reference}/deliver", [
            'delivered_at' => now()->format('Y-m-d H:i:s'),
            'received_by_name' => $this->customer->name,
        ])->assertRedirect();

        $problem->refresh();
        $this->assertSame(DeliveryProblem::STATUS_RESOLVED, $problem->status);
        $this->assertNotNull($problem->resolved_at);

        $this->expectException(LogicException::class);
        $problem->delete();
    }

    public function test_replace_and_refund_triage_respect_critical_gates_and_collection_problem_blocks_handover(): void
    {
        // 1. Refund triage must NEVER auto-refund payment_status
        [$refundOrder] = $this->createPaidOrder();
        $refundProb = DeliveryProblem::create([
            'reference' => 'PRB-2026-90002',
            'order_id' => $refundOrder->id,
            'submitted_by_user_id' => $this->customer->id,
            'submitted_by_actor_type' => 'customer',
            'problem_type' => DeliveryProblem::TYPE_DAMAGED_ITEM,
            'description' => 'Chassis crushed on arrival.',
            'status' => DeliveryProblem::STATUS_REPORTED,
        ]);

        $this->actingAs($this->sales)->post("/admin/fulfilment/problems/{$refundProb->reference}/triage", [
            'triage_decision' => 'refund',
            'customer_resolution_note' => 'Escalated to Owner Refund Workflow pending bank details verification.',
            'triage_notes' => 'Sales forwarded to refund workflow; awaiting Owner approval.',
        ])->assertRedirect();

        $refundOrder->refresh();
        $refundProb->refresh();
        $this->assertSame(Order::PAYMENT_PAID, $refundOrder->payment_status);
        $this->assertSame(DeliveryProblem::STATUS_TRIAGE_REFUND, $refundProb->status);

        // 2. Replace triage must NOT mutate inventory automatically or substitute SKUs
        [$replaceOrder] = $this->createPaidOrder();
        $replaceProb = DeliveryProblem::create([
            'reference' => 'PRB-2026-90003',
            'order_id' => $replaceOrder->id,
            'submitted_by_user_id' => $this->customer->id,
            'submitted_by_actor_type' => 'customer',
            'problem_type' => DeliveryProblem::TYPE_WRONG_ITEM,
            'description' => 'Wrong specification unit arrived.',
            'status' => DeliveryProblem::STATUS_REPORTED,
        ]);

        $onHandBeforeReplace = $this->inventory->on_hand;
        $this->actingAs($this->owner)->post("/admin/fulfilment/problems/{$replaceProb->reference}/triage", [
            'triage_decision' => 'replace',
            'customer_resolution_note' => 'Replacement review opened pending item return inspection.',
            'triage_notes' => 'Hold stock move until faulty item returned & inspected.',
        ])->assertRedirect();

        $this->inventory->refresh();
        $replaceProb->refresh();
        $this->assertSame($onHandBeforeReplace, $this->inventory->on_hand);
        $this->assertSame(DeliveryProblem::STATUS_TRIAGE_REPLACE, $replaceProb->status);

        // 3. Collection counter problem blocks marking order Collected until resolved
        [$pickupOrder] = $this->createPaidOrder([
            'fulfilment_type' => 'collection',
            'delivery_address' => null,
            'fulfilment_status' => Order::FULFILMENT_READY_FOR_COLLECTION,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'dispatched_at' => null,
            'ready_for_collection_at' => now()->subHours(2),
        ]);
        $codeService = app(OrderCollectionCodeService::class);
        $codeRecord = $codeService->generateForOrder($pickupOrder, $this->sales);
        $plainCode = $codeService->decryptForCustomer($codeRecord);

        $this->actingAs($this->sales)->post("/admin/fulfilment/{$pickupOrder->reference}/counter-problem", [
            'problem_type' => 'collection_issue',
            'description' => 'Customer noticed cracked bezel during counter inspection.',
        ])->assertRedirect();

        $pickupOrder->refresh();
        $this->assertTrue($pickupOrder->hasOpenDeliveryProblem());
        $this->assertFalse($pickupOrder->canHandover());

        $this->expectException(LogicException::class);
        app(OrderFulfilmentService::class)->executeHandover($pickupOrder, [
            'collector_name' => $pickupOrder->customer_name,
            'collector_phone' => $pickupOrder->customer_phone,
            'collection_code' => $plainCode,
            'is_owner_override' => false,
        ], $this->sales);
    }
}

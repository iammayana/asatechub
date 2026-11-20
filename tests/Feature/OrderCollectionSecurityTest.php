<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderCollectionCode;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\OrderCollectionCodeService;
use App\Services\OrderFulfilmentService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use RuntimeException;
use Tests\TestCase;

class OrderCollectionSecurityTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;
    protected User $sales;
    protected User $technician;
    protected User $customer;
    protected Product $product;
    protected Inventory $inventory;
    protected OrderCollectionCodeService $codeService;
    protected OrderFulfilmentService $fulfilmentService;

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
            ['slug' => 'laptops-security-test'],
            ['name' => 'Laptops Security Test', 'is_active' => true]
        );

        $this->product = Product::create([
            'category_id' => $category->id,
            'name' => 'Latitude 7490 Security Test',
            'slug' => 'latitude-7490-security-' . uniqid(),
            'sku' => 'LAT-7490-' . rand(100, 999),
            'brand' => 'Dell',
            'model' => '7490',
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
            'reserved' => 1,
            'safety_stock' => 1,
            'low_stock_threshold' => 2,
            'movement_version' => 1,
        ]);

        $this->codeService = app(OrderCollectionCodeService::class);
        $this->fulfilmentService = app(OrderFulfilmentService::class);
    }

    protected function createReadyOrder(): array
    {
        $ref = 'ASH-' . date('Y') . '-' . str_pad((string) rand(1000, 9999), 4, '0', STR_PAD_LEFT);
        $order = Order::create([
            'reference' => $ref,
            'user_id' => $this->customer->id,
            'customer_name' => 'Aminu Kano',
            'customer_email' => 'aminu@example.com',
            'customer_phone' => '08022334455',
            'fulfilment_type' => 'collection',
            'fulfilment_status' => Order::FULFILMENT_PACKED,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'payment_status' => Order::PAYMENT_PAID,
            'subtotal_kobo' => 35000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 35000000,
            'paid_at' => now(),
            'expires_at' => now()->addHours(24),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'product_spec_summary' => '16GB RAM / 512GB SSD',
            'unit_price_kobo' => 35000000,
            'quantity' => 1,
            'picked_quantity' => 1,
            'line_total_kobo' => 35000000,
        ]);

        $this->fulfilmentService->markReady($order, $this->sales);
        $order->refresh();
        $rawCode = $this->codeService->decryptForCustomer($order->activeCollectionCode()->first());

        return [$order, $rawCode];
    }

    public function test_secret_fail_closed_when_key_is_missing(): void
    {
        config(['auth.collection_code_secrets' => []]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cryptographic failure: Unknown, missing, or revoked collection code key version');

        $ref = 'ASH-' . date('Y') . '-9999';
        $order = Order::create([
            'reference' => $ref,
            'user_id' => $this->customer->id,
            'customer_name' => 'Fail Closed',
            'customer_email' => 'fail@example.com',
            'customer_phone' => '08012345678',
            'fulfilment_type' => 'collection',
            'fulfilment_status' => Order::FULFILMENT_PROCESSING,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'payment_status' => Order::PAYMENT_PAID,
            'subtotal_kobo' => 35000000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 35000000,
            'paid_at' => now(),
            'expires_at' => now()->addHours(24),
        ]);

        $this->codeService->generateForOrder($order, $this->owner);
    }

    public function test_non_consuming_pre_check_validates_without_consuming_code(): void
    {
        [$order, $rawCode] = $this->createReadyOrder();

        $response = $this->actingAs($this->sales)->postJson(
            route('admin.fulfilment.check-code', $order->reference),
            ['collection_code' => $rawCode]
        );

        $response->assertOk()
            ->assertJson([
                'valid' => true,
                'message' => 'Collection code verified. Ready for physical handover.',
            ]);

        $activeCode = $order->activeCollectionCode()->first();
        $this->assertNotNull($activeCode);
        $this->assertSame(OrderCollectionCode::STATUS_ACTIVE, $activeCode->status);
        $this->assertSame(0, $activeCode->failed_attempts);
        $this->assertNull($order->handover);
    }

    public function test_invalid_code_increments_failed_attempts_autonomously(): void
    {
        [$order, $rawCode] = $this->createReadyOrder();

        $response = $this->actingAs($this->sales)->postJson(
            route('admin.fulfilment.check-code', $order->reference),
            ['collection_code' => '999999']
        );

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['collection_code']);
        $this->assertStringContainsString('4 attempt(s) remaining', $response->json('errors.collection_code.0'));

        $activeCode = $order->activeCollectionCode()->first();
        $this->assertSame(1, $activeCode->failed_attempts);
        $this->assertSame(OrderCollectionCode::STATUS_ACTIVE, $activeCode->status);
    }

    public function test_five_failed_attempts_locks_code_for_thirty_minutes(): void
    {
        [$order, $rawCode] = $this->createReadyOrder();

        for ($i = 1; $i <= 4; $i++) {
            $this->actingAs($this->sales)->postJson(
                route('admin.fulfilment.check-code', $order->reference),
                ['collection_code' => '00000' . $i]
            );
        }

        // 5th attempt locks the code
        $response5 = $this->actingAs($this->sales)->postJson(
            route('admin.fulfilment.check-code', $order->reference),
            ['collection_code' => '000005']
        );

        $response5->assertStatus(422)
            ->assertJsonValidationErrors(['collection_code']);
        $this->assertStringContainsString('locked for 30 minutes', $response5->json('errors.collection_code.0'));

        $activeCode = $order->collectionCodes()->latest('id')->first();
        $this->assertNotNull($activeCode);
        $this->assertSame(5, $activeCode->failed_attempts);
        $this->assertSame(OrderCollectionCode::STATUS_LOCKED, $activeCode->status);
        $this->assertNotNull($activeCode->locked_until);
        $this->assertTrue($activeCode->isLocked());
    }

    public function test_domain_separation_prevents_code_reuse_across_orders(): void
    {
        [$order1, $code1] = $this->createReadyOrder();
        [$order2, $code2] = $this->createReadyOrder();

        // Attempting to use code1 on order2 must fail
        $response = $this->actingAs($this->sales)->postJson(
            route('admin.fulfilment.check-code', $order2->reference),
            ['collection_code' => $code1]
        );

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['collection_code']);
    }

    public function test_code_reissuance_revokes_old_code_and_issues_new_active_code(): void
    {
        [$order, $initialCode] = $this->createReadyOrder();
        $initialModel = $order->activeCollectionCode()->first();

        $response = $this->actingAs($this->owner)->post(
            route('admin.fulfilment.reissue-code', $order->reference)
        );

        $response->assertRedirect(route('admin.fulfilment.show', $order->reference));

        $initialModel->refresh();
        $this->assertSame(OrderCollectionCode::STATUS_REVOKED, $initialModel->status);

        $newActiveCode = $order->activeCollectionCode()->first();
        $this->assertNotNull($newActiveCode);
        $this->assertNotSame($initialModel->id, $newActiveCode->id);
        $this->assertSame(OrderCollectionCode::STATUS_ACTIVE, $newActiveCode->status);
        $this->assertSame($initialModel->id, $newActiveCode->reissued_from_id);
    }

    public function test_owner_emergency_override_succeeds_without_code_while_sales_is_forbidden(): void
    {
        [$order, $rawCode] = $this->createReadyOrder();

        // 1. Sales attempting override returns 403 Forbidden
        $salesOverrideResponse = $this->actingAs($this->sales)->post(
            route('admin.fulfilment.handover', $order->reference),
            [
                'is_owner_override' => true,
                'owner_override_reason' => 'Customer phone battery died, verified via NIN and driver license.',
                'collector_name' => 'Balarabe Musa',
                'collector_phone' => '08033445566',
                'collector_relationship' => 'self',
                'id_type_presented' => 'national_id',
                'id_reference_masked' => 'NIN-***4421',
                'recipient_signature_present' => true,
            ]
        );

        $salesOverrideResponse->assertForbidden();

        // 2. Owner executing override succeeds
        $ownerOverrideResponse = $this->actingAs($this->owner)->post(
            route('admin.fulfilment.handover', $order->reference),
            [
                'is_owner_override' => true,
                'owner_override_reason' => 'Customer phone battery died, verified via NIN and driver license.',
                'collector_name' => 'Balarabe Musa',
                'collector_phone' => '08033445566',
                'collector_relationship' => 'self',
                'id_type_presented' => 'national_id',
                'id_reference_masked' => 'NIN-***4421',
                'recipient_signature_present' => true,
                'notes' => 'Handed over in main showroom Kaduna.',
            ]
        );

        $ownerOverrideResponse->assertRedirect(route('admin.fulfilment.show', $order->reference));

        $order->refresh();
        $this->assertSame(Order::FULFILMENT_COLLECTED, $order->fulfilment_status);
        $this->assertSame(Order::STOCK_DEDUCTED, $order->stock_reservation_status);
        $this->assertNotNull($order->handover);
        $this->assertTrue($order->handover->is_owner_override);
        $this->assertSame('Customer phone battery died, verified via NIN and driver license.', $order->handover->owner_override_reason);
    }
}

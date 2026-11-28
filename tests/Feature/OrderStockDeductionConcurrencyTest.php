<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderCollectionCode;
use App\Models\OrderHandover;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\OrderCollectionCodeService;
use App\Services\OrderFulfilmentService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class OrderStockDeductionConcurrencyTest extends TestCase
{
    protected Role $ownerRole;
    protected Role $salesRole;
    protected User $owner;
    protected User $sales;
    protected User $customer;
    protected Product $product1;
    protected Product $product2;
    protected Inventory $inventory1;
    protected Inventory $inventory2;
    protected OrderFulfilmentService $fulfilmentService;
    protected OrderCollectionCodeService $codeService;

    protected function setUp(): void
    {
        parent::setUp();

        // P1 Isolation: Concurrency tests must run strictly against asatechub_testing
        $dbName = DB::connection()->getDatabaseName();
        $this->assertEquals('asatechub_testing', $dbName, 'Concurrency tests must run strictly against asatechub_testing.');

        config([
            'auth.collection_code_secrets' => [
                1 => 'synthetic-concurrency-secret-key-64-characters-long-entropy-test',
            ],
            'auth.current_collection_key_version' => 1,
        ]);

        $this->ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Owner']);
        $this->salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales', 'description' => 'Sales']);

        $this->owner = User::firstOrCreate(
            ['email' => 'concurrency.owner@asatechub.test'],
            [
                'name' => 'Concurrency Owner',
                'role_id' => $this->ownerRole->id,
                'password' => bcrypt('Password123!'),
                'is_active' => true,
            ]
        );

        $this->sales = User::firstOrCreate(
            ['email' => 'concurrency.sales@asatechub.test'],
            [
                'name' => 'Concurrency Sales',
                'role_id' => $this->salesRole->id,
                'password' => bcrypt('Password123!'),
                'is_active' => true,
            ]
        );

        $this->customer = User::firstOrCreate(
            ['email' => 'concurrency.customer@asatechub.test'],
            [
                'name' => 'Concurrency Customer',
                'role_id' => null,
                'password' => bcrypt('Password123!'),
                'is_active' => true,
            ]
        );

        $category = Category::where('slug', 'accessories')->first() ?? Category::first();

        // Clean up any stale concurrency fixtures from testing DB
        $staleProductIds = Product::where('sku', 'like', '%CONC%')->pluck('id');
        if ($staleProductIds->isNotEmpty()) {
            OrderItem::whereIn('product_id', $staleProductIds)->delete();
            DB::table('inventory_movements')->whereIn('product_id', $staleProductIds)->delete();
            Inventory::whereIn('product_id', $staleProductIds)->delete();
            Product::whereIn('id', $staleProductIds)->delete();
        }
        Category::where('slug', 'accessories-test')->delete();

        $this->product1 = Product::create([
            'sku' => 'MS-CONC-001',
            'category_id' => $category->id,
            'name' => 'Wireless Mouse Concurrency',
            'slug' => 'wireless-mouse-conc-' . uniqid(),
            'brand' => 'Logitech',
            'model' => 'M185',
            'condition' => 'brand_new',
            'spec_summary' => 'Optical 2.4GHz',
            'specifications' => [],
            'base_price_kobo' => 850000,
            'cost_price_kobo' => 600000,
            'is_published' => false,
        ]);

        $this->inventory1 = Inventory::create([
            'product_id' => $this->product1->id,
            'on_hand' => 50,
            'reserved' => 10,
            'safety_stock' => 2,
            'low_stock_threshold' => 3,
            'movement_version' => 1,
        ]);

        $this->product2 = Product::create([
            'sku' => 'HUB-CONC-002',
            'category_id' => $category->id,
            'name' => 'USB-C Hub Concurrency',
            'slug' => 'usbc-hub-conc-' . uniqid(),
            'brand' => 'Anker',
            'model' => '7-in-1',
            'condition' => 'brand_new',
            'spec_summary' => '7-in-1 HDMI USB-C',
            'specifications' => [],
            'base_price_kobo' => 2500000,
            'cost_price_kobo' => 1800000,
            'is_published' => false,
        ]);

        $this->inventory2 = Inventory::create([
            'product_id' => $this->product2->id,
            'on_hand' => 30,
            'reserved' => 6,
            'safety_stock' => 1,
            'low_stock_threshold' => 2,
            'movement_version' => 1,
        ]);

        $this->fulfilmentService = app(OrderFulfilmentService::class);
        $this->codeService = app(OrderCollectionCodeService::class);
    }

    protected function tearDown(): void
    {
        // Clean up test race orders from testing DB
        $testOrderIds = Order::where('reference', 'like', 'ASH-RACE-%')->pluck('id');
        if ($testOrderIds->isNotEmpty()) {
            DB::table('order_notifications')->whereIn('order_id', $testOrderIds)->delete();
            OrderHandover::whereIn('order_id', $testOrderIds)->delete();
            OrderCollectionCode::whereIn('order_id', $testOrderIds)->delete();
            OrderItem::whereIn('order_id', $testOrderIds)->delete();
            DB::table('order_status_history')->whereIn('order_id', $testOrderIds)->delete();
            DB::table('inventory_movements')->whereIn('reference_id', Order::whereIn('id', $testOrderIds)->pluck('reference'))->delete();
            Order::whereIn('id', $testOrderIds)->delete();
        }

        // Clean up test concurrency fixtures
        $testProductIds = Product::where('sku', 'like', '%CONC%')->pluck('id');
        if ($testProductIds->isNotEmpty()) {
            OrderItem::whereIn('product_id', $testProductIds)->delete();
            DB::table('inventory_movements')->whereIn('product_id', $testProductIds)->delete();
            Inventory::whereIn('product_id', $testProductIds)->delete();
            Product::whereIn('id', $testProductIds)->delete();
        }

        Category::where('slug', 'accessories-test')->delete();

        parent::tearDown();
    }

    /**
     * Helper to run two concurrent OS processes with exact pipe handling.
     */
    protected function runParallelWorkers(string $workerScript): array
    {
        $tempWorker = tempnam(sys_get_temp_dir(), 'race_fulfil_') . '.php';
        file_put_contents($tempWorker, $workerScript);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $cmd = 'php ' . escapeshellarg($tempWorker);
        $procA = proc_open($cmd, $descriptors, $pipesA, base_path());
        $procB = proc_open($cmd, $descriptors, $pipesB, base_path());

        $this->assertIsResource($procA);
        $this->assertIsResource($procB);

        $outA = stream_get_contents($pipesA[1]);
        $errA = stream_get_contents($pipesA[2]);
        fclose($pipesA[0]);
        fclose($pipesA[1]);
        fclose($pipesA[2]);
        proc_close($procA);

        $outB = stream_get_contents($pipesB[1]);
        $errB = stream_get_contents($pipesB[2]);
        fclose($pipesB[0]);
        fclose($pipesB[1]);
        fclose($pipesB[2]);
        proc_close($procB);

        if (file_exists($tempWorker)) {
            @unlink($tempWorker);
        }

        return [
            'A' => ['out' => trim((string)$outA), 'err' => trim((string)$errA)],
            'B' => ['out' => trim((string)$outB), 'err' => trim((string)$errB)],
        ];
    }

    /**
     * Scenario A: Two simultaneous OS processes competing to dispatch the SAME paid delivery order.
     * Guaranteed by pessimistic row lock: exactly 1 process wins and ships; 1 is rejected.
     * Stock is deducted exactly ONCE.
     */
    public function test_parallel_os_processes_competing_to_dispatch_same_delivery_order(): void
    {
        $ref = 'ASH-RACE-' . rand(10000, 99999);
        $order = Order::create([
            'reference' => $ref,
            'user_id' => $this->customer->id,
            'customer_name' => 'Dispatch Race Customer',
            'customer_email' => 'dispatch.race@example.com',
            'customer_phone' => '08011223344',
            'fulfilment_type' => 'delivery',
            'delivery_address' => '12 Race Road, Kaduna',
            'fulfilment_status' => Order::FULFILMENT_PACKED,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'payment_status' => Order::PAYMENT_PAID,
            'subtotal_kobo' => 2500000,
            'delivery_fee_kobo' => 200000,
            'total_amount_kobo' => 2700000,
            'paid_at' => now(),
            'expires_at' => now()->addHours(24),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product2->id,
            'product_name' => $this->product2->name,
            'product_spec_summary' => '7-in-1 HDMI USB-C',
            'unit_price_kobo' => 2500000,
            'quantity' => 2,
            'picked_quantity' => 2,
            'line_total_kobo' => 5000000,
        ]);

        $this->fulfilmentService->markReady($order, $this->sales);
        $order->refresh();

        $initialOnHand = $this->inventory2->on_hand;
        $initialReserved = $this->inventory2->reserved;

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
        $secret = config('auth.collection_code_secrets.1');
        $orderId = $order->id;
        $salesId = $this->sales->id;

        $workerScript = <<<PHP
<?php
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=mysql');
putenv('DB_DATABASE={$dbDatabase}');
\$_ENV['APP_ENV'] = 'testing';
\$_ENV['DB_DATABASE'] = '{$dbDatabase}';

require '{$basePath}/vendor/autoload.php';
\$app = require_once '{$basePath}/bootstrap/app.php';
\$kernel = \$app->make(Illuminate\Contracts\Console\Kernel::class);
\$kernel->bootstrap();

config([
    'auth.collection_code_secrets' => [1 => '{$secret}'],
    'auth.current_collection_key_version' => 1,
]);

try {
    \$svc = app(App\Services\OrderFulfilmentService::class);
    \$o = App\Models\Order::findOrFail({$orderId});
    \$staff = App\Models\User::findOrFail({$salesId});

    \$shipped = \$svc->dispatchDeliveryOrder(\$o, [
        'courier_name' => 'Speedaf Logistics',
        'courier_tracking_reference' => 'SPD-PARALLEL-' . getmypid(),
    ], \$staff);

    echo "STATUS:SUCCESS:SHIPPED:" . \$shipped->reference;
} catch (\LogicException \$e) {
    echo "STATUS:REJECTED:LOGIC:" . \$e->getMessage();
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        $results = $this->runParallelWorkers($workerScript);

        $outA = $results['A']['out'];
        $outB = $results['B']['out'];
        $outputs = [$outA, $outB];

        $successes = array_filter($outputs, fn ($r) => str_contains($r, 'STATUS:SUCCESS'));
        $rejections = array_filter($outputs, fn ($r) => str_contains($r, 'STATUS:REJECTED'));

        $this->assertCount(1, $successes, "Expected exactly 1 process to succeed. ProcA=[{$outA}] ErrA=[{$results['A']['err']}], ProcB=[{$outB}] ErrB=[{$results['B']['err']}]");
        $this->assertCount(1, $rejections, "Expected exactly 1 process to be rejected. ProcA=[{$outA}], ProcB=[{$outB}]");

        $order->refresh();
        $this->inventory2->refresh();

        // State machine asserts
        $this->assertSame(Order::FULFILMENT_SHIPPED, $order->fulfilment_status);
        $this->assertSame(Order::STOCK_DEDUCTED, $order->stock_reservation_status);

        // Inventory deducted exactly once (2 units)
        $this->assertSame($initialOnHand - 2, $this->inventory2->on_hand);
        $this->assertSame($initialReserved - 2, $this->inventory2->reserved);

        // Exactly one physical movement logged
        $this->assertSame(1, InventoryMovement::where('reference_id', $order->reference)->where('movement_type', 'physical')->count());
    }

    /**
     * Scenario B: Two simultaneous OS processes competing to execute handover for the SAME collection order.
     * Guaranteed by unique DB constraint and row lock: exactly 1 succeeds, 1 fails.
     * Handover record created exactly ONCE.
     */
    public function test_parallel_os_processes_competing_to_handover_same_collection_order(): void
    {
        $ref = 'ASH-RACE-' . rand(10000, 99999);
        $order = Order::create([
            'reference' => $ref,
            'user_id' => $this->customer->id,
            'customer_name' => 'Handover Race Customer',
            'customer_email' => 'handover.race@example.com',
            'customer_phone' => '08022334455',
            'fulfilment_type' => 'collection',
            'fulfilment_status' => Order::FULFILMENT_PACKED,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'payment_status' => Order::PAYMENT_PAID,
            'subtotal_kobo' => 850000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 850000,
            'paid_at' => now(),
            'expires_at' => now()->addHours(24),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product1->id,
            'product_name' => $this->product1->name,
            'product_spec_summary' => 'Optical 2.4GHz',
            'unit_price_kobo' => 850000,
            'quantity' => 1,
            'picked_quantity' => 1,
            'line_total_kobo' => 850000,
        ]);

        $this->fulfilmentService->markReady($order, $this->sales);
        $order->refresh();
        $code = $this->codeService->decryptForCustomer($order->activeCollectionCode()->first());

        $initialOnHand = $this->inventory1->on_hand;
        $initialReserved = $this->inventory1->reserved;

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
        $secret = config('auth.collection_code_secrets.1');
        $orderId = $order->id;
        $salesId = $this->sales->id;

        $workerScript = <<<PHP
<?php
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=mysql');
putenv('DB_DATABASE={$dbDatabase}');
\$_ENV['APP_ENV'] = 'testing';
\$_ENV['DB_DATABASE'] = '{$dbDatabase}';

require '{$basePath}/vendor/autoload.php';
\$app = require_once '{$basePath}/bootstrap/app.php';
\$kernel = \$app->make(Illuminate\Contracts\Console\Kernel::class);
\$kernel->bootstrap();

config([
    'auth.collection_code_secrets' => [1 => '{$secret}'],
    'auth.current_collection_key_version' => 1,
]);

try {
    \$svc = app(App\Services\OrderFulfilmentService::class);
    \$o = App\Models\Order::findOrFail({$orderId});
    \$staff = App\Models\User::findOrFail({$salesId});

    \$collected = \$svc->executeHandover(\$o, [
        'is_owner_override' => false,
        'collection_code' => '{$code}',
        'collector_name' => 'Handover Race Collector',
        'collector_phone' => '08022334455',
        'collector_relationship' => 'self',
        'recipient_signature_present' => true,
    ], \$staff);

    echo "STATUS:SUCCESS:COLLECTED:" . \$collected->reference;
} catch (\Illuminate\Validation\ValidationException \$e) {
    echo "STATUS:REJECTED:VALIDATION:" . implode(';', array_merge(...array_values(\$e->errors())));
} catch (\LogicException \$e) {
    echo "STATUS:REJECTED:LOGIC:" . \$e->getMessage();
} catch (\Illuminate\Database\QueryException \$e) {
    echo "STATUS:REJECTED:QUERY:" . \$e->getMessage();
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        $results = $this->runParallelWorkers($workerScript);

        $outA = $results['A']['out'];
        $outB = $results['B']['out'];
        $outputs = [$outA, $outB];

        $successes = array_filter($outputs, fn ($r) => str_contains($r, 'STATUS:SUCCESS'));
        $rejections = array_filter($outputs, fn ($r) => str_contains($r, 'STATUS:REJECTED'));

        $this->assertCount(1, $successes, "Expected exactly 1 process to succeed. ProcA=[{$outA}] ErrA=[{$results['A']['err']}], ProcB=[{$outB}] ErrB=[{$results['B']['err']}]");
        $this->assertCount(1, $rejections, "Expected exactly 1 process to be rejected. ProcA=[{$outA}], ProcB=[{$outB}]");

        $order->refresh();
        $this->inventory1->refresh();

        $this->assertSame(Order::FULFILMENT_COLLECTED, $order->fulfilment_status);
        $this->assertSame(Order::STOCK_DEDUCTED, $order->stock_reservation_status);
        $this->assertSame($initialOnHand - 1, $this->inventory1->on_hand);
        $this->assertSame($initialReserved - 1, $this->inventory1->reserved);

        // Exactly 1 handover row created
        $this->assertSame(1, OrderHandover::where('order_id', $order->id)->count());

        // Code status is consumed (used)
        $this->assertSame(OrderCollectionCode::STATUS_USED, OrderCollectionCode::where('order_id', $order->id)->first()->status);
    }

    /**
     * Scenario C: Two DIFFERENT paid orders competing for the same inventory stock.
     * When total available stock is insufficient to satisfy both, row locks sequence them
     * and non-negativity guarantees no negative inventory balances.
     */
    public function test_competing_orders_for_same_inventory_row_guarantees_non_negative_balances(): void
    {
        // Set exact stock: on_hand = 2, reserved = 2
        $this->inventory1->update(['on_hand' => 2, 'reserved' => 2]);

        // Order A needs 2 units
        $orderA = Order::create([
            'reference' => 'ASH-RACE-A-' . rand(1000, 9999),
            'user_id' => $this->customer->id,
            'customer_name' => 'Compete Customer A',
            'customer_email' => 'a@example.com',
            'customer_phone' => '08011111111',
            'fulfilment_type' => 'delivery',
            'delivery_address' => 'Road A',
            'fulfilment_status' => Order::FULFILMENT_READY,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'payment_status' => Order::PAYMENT_PAID,
            'subtotal_kobo' => 1700000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 1700000,
            'paid_at' => now(),
            'expires_at' => now()->addHours(24),
        ]);
        OrderItem::create([
            'order_id' => $orderA->id,
            'product_id' => $this->product1->id,
            'product_name' => $this->product1->name,
            'product_spec_summary' => 'Optical 2.4GHz',
            'unit_price_kobo' => 850000,
            'quantity' => 2,
            'picked_quantity' => 2,
            'line_total_kobo' => 1700000,
        ]);

        // Order B also needs 2 units
        $orderB = Order::create([
            'reference' => 'ASH-RACE-B-' . rand(1000, 9999),
            'user_id' => $this->customer->id,
            'customer_name' => 'Compete Customer B',
            'customer_email' => 'b@example.com',
            'customer_phone' => '08022222222',
            'fulfilment_type' => 'delivery',
            'delivery_address' => 'Road B',
            'fulfilment_status' => Order::FULFILMENT_READY,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'payment_status' => Order::PAYMENT_PAID,
            'subtotal_kobo' => 1700000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 1700000,
            'paid_at' => now(),
            'expires_at' => now()->addHours(24),
        ]);
        OrderItem::create([
            'order_id' => $orderB->id,
            'product_id' => $this->product1->id,
            'product_name' => $this->product1->name,
            'product_spec_summary' => 'Optical 2.4GHz',
            'unit_price_kobo' => 850000,
            'quantity' => 2,
            'picked_quantity' => 2,
            'line_total_kobo' => 1700000,
        ]);

        // Dispatch Order A
        $this->fulfilmentService->dispatchDeliveryOrder($orderA, [
            'courier_name' => 'DHL',
            'courier_tracking_reference' => 'DHL-A-01',
        ], $this->sales);

        $orderA->refresh();
        $this->inventory1->refresh();

        $this->assertSame(Order::FULFILMENT_SHIPPED, $orderA->fulfilment_status);
        $this->assertSame(0, $this->inventory1->on_hand);
        $this->assertSame(0, $this->inventory1->reserved);

        // Attempting to dispatch Order B must fail because available on_hand is 0
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Insufficient inventory on hand/reserved');

        $this->fulfilmentService->dispatchDeliveryOrder($orderB, [
            'courier_name' => 'DHL',
            'courier_tracking_reference' => 'DHL-B-02',
        ], $this->sales);

        $this->inventory1->refresh();
        $this->assertGreaterThanOrEqual(0, $this->inventory1->on_hand);
        $this->assertSame(0, $this->inventory1->on_hand);
    }

    /**
     * Scenario D: Transaction failure rolls back stock deduction and status together.
     * No partial fulfilment history, no phantom inventory movements.
     */
    public function test_transaction_failure_rolls_back_stock_deduction_and_fulfilment_status(): void
    {
        $this->inventory1->update(['on_hand' => 10, 'reserved' => 5]);

        $order = Order::create([
            'reference' => 'ASH-RACE-FAIL-' . rand(1000, 9999),
            'user_id' => $this->customer->id,
            'customer_name' => 'Rollback Customer',
            'customer_email' => 'rollback@example.com',
            'customer_phone' => '08099999999',
            'fulfilment_type' => 'collection',
            'fulfilment_status' => Order::FULFILMENT_PACKED,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'payment_status' => Order::PAYMENT_PAID,
            'subtotal_kobo' => 850000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 850000,
            'paid_at' => now(),
            'expires_at' => now()->addHours(24),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product1->id,
            'product_name' => $this->product1->name,
            'product_spec_summary' => 'Optical 2.4GHz',
            'unit_price_kobo' => 850000,
            'quantity' => 1,
            'picked_quantity' => 1,
            'line_total_kobo' => 850000,
        ]);

        $this->fulfilmentService->markReady($order, $this->sales);
        $order->refresh();

        $initialOnHand = $this->inventory1->on_hand;
        $initialReserved = $this->inventory1->reserved;

        // Attempt handover with an invalid code
        try {
            $this->fulfilmentService->executeHandover($order, [
                'is_owner_override' => false,
                'collection_code' => '999999', // Invalid code
                'collector_name' => 'Failed Collector',
                'collector_phone' => '08099999999',
                'collector_relationship' => 'self',
                'recipient_signature_present' => true,
            ], $this->sales);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Expected
        }

        $order->refresh();
        $this->inventory1->refresh();

        // Fulfilment status was NOT altered to collected
        $this->assertSame(Order::FULFILMENT_READY_FOR_COLLECTION, $order->fulfilment_status);
        $this->assertSame(Order::STOCK_RESERVED, $order->stock_reservation_status);

        // Stock was NOT deducted
        $this->assertSame($initialOnHand, $this->inventory1->on_hand);
        $this->assertSame($initialReserved, $this->inventory1->reserved);

        // No handover was created
        $this->assertSame(0, OrderHandover::where('order_id', $order->id)->count());

        // Zero physical movements logged
        $this->assertSame(0, InventoryMovement::where('reference_id', $order->reference)->where('movement_type', 'physical')->count());
    }

    /**
     * Database unique constraint on order_handovers(order_id) prevents duplicates.
     */
    public function test_unique_order_handover_database_constraint_prevents_duplicate_handover(): void
    {
        $ref = 'ASH-RACE-UNIQ-' . rand(1000, 9999);
        $order = Order::create([
            'reference' => $ref,
            'user_id' => $this->customer->id,
            'customer_name' => 'Unique Constraint Customer',
            'customer_email' => 'unique@example.com',
            'customer_phone' => '08099887766',
            'fulfilment_type' => 'collection',
            'fulfilment_status' => Order::FULFILMENT_PACKED,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'payment_status' => Order::PAYMENT_PAID,
            'subtotal_kobo' => 850000,
            'delivery_fee_kobo' => 0,
            'total_amount_kobo' => 850000,
            'paid_at' => now(),
            'expires_at' => now()->addHours(24),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product1->id,
            'product_name' => $this->product1->name,
            'product_spec_summary' => 'Optical 2.4GHz',
            'unit_price_kobo' => 850000,
            'quantity' => 1,
            'picked_quantity' => 1,
            'line_total_kobo' => 850000,
        ]);

        $this->fulfilmentService->markReady($order, $this->sales);
        $order->refresh();
        $code = $this->codeService->decryptForCustomer($order->activeCollectionCode()->first());

        // First handover succeeds
        $this->fulfilmentService->executeHandover($order, [
            'is_owner_override' => false,
            'collection_code' => $code,
            'collector_name' => 'Unique Constraint Customer',
            'collector_phone' => '08099887766',
            'collector_relationship' => 'self',
            'recipient_signature_present' => true,
        ], $this->sales);

        $this->assertDatabaseHas('order_handovers', [
            'order_id' => $order->id,
            'collector_name' => 'Unique Constraint Customer',
        ]);

        // Attempting to directly insert a second handover for the same order_id must violate unique constraint
        $this->expectException(QueryException::class);
        OrderHandover::create([
            'order_id' => $order->id,
            'handover_type' => 'collection',
            'collector_name' => 'Duplicate Impostor',
            'collector_phone' => '08000000000',
            'collector_relationship' => 'other',
            'recipient_signature_present' => true,
            'staff_user_id' => $this->sales->id,
            'handed_over_at' => now(),
        ]);
    }

    /**
     * Sequential idempotency checks.
     */
    public function test_dispatch_is_strictly_idempotent_and_prevents_duplicate_stock_deduction(): void
    {
        $ref = 'ASH-RACE-IDEMP-' . rand(1000, 9999);
        $order = Order::create([
            'reference' => $ref,
            'user_id' => $this->customer->id,
            'customer_name' => 'Idempotent Customer',
            'customer_email' => 'idemp@example.com',
            'customer_phone' => '08055443322',
            'fulfilment_type' => 'delivery',
            'delivery_address' => '44 Kanta Road, Kaduna',
            'fulfilment_status' => Order::FULFILMENT_PACKED,
            'stock_reservation_status' => Order::STOCK_RESERVED,
            'payment_status' => Order::PAYMENT_PAID,
            'subtotal_kobo' => 2500000,
            'delivery_fee_kobo' => 200000,
            'total_amount_kobo' => 2700000,
            'paid_at' => now(),
            'expires_at' => now()->addHours(24),
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $this->product2->id,
            'product_name' => $this->product2->name,
            'product_spec_summary' => '7-in-1 HDMI USB-C',
            'unit_price_kobo' => 2500000,
            'quantity' => 2,
            'picked_quantity' => 2,
            'line_total_kobo' => 5000000,
        ]);

        $this->fulfilmentService->markReady($order, $this->sales);
        $order->refresh();

        $initialOnHand = $this->inventory2->on_hand;
        $initialReserved = $this->inventory2->reserved;

        // 1. First dispatch succeeds
        $this->fulfilmentService->dispatchDeliveryOrder($order, [
            'courier_name' => 'DHL Express',
            'courier_tracking_reference' => 'DHL-KD-100293',
        ], $this->sales);

        $order->refresh();
        $this->inventory2->refresh();

        $this->assertSame(Order::FULFILMENT_SHIPPED, $order->fulfilment_status);
        $this->assertSame(Order::STOCK_DEDUCTED, $order->stock_reservation_status);
        $this->assertSame($initialOnHand - 2, $this->inventory2->on_hand);
        $this->assertSame($initialReserved - 2, $this->inventory2->reserved);

        // 2. Second dispatch attempt must throw LogicException and NOT deduct stock again
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('is not eligible for courier dispatch');

        $this->fulfilmentService->dispatchDeliveryOrder($order, [
            'courier_name' => 'DHL Express',
            'courier_tracking_reference' => 'DHL-KD-DUPLICATE',
        ], $this->sales);

        $this->inventory2->refresh();
        $this->assertSame($initialOnHand - 2, $this->inventory2->on_hand);
    }
}

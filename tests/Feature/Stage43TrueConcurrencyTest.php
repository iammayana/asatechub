<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\StockIn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Stage 4.3 True Concurrency Verification Suite
 *
 * Executes isolated multi-process concurrency races using proc_open against
 * independent MariaDB connections on the asatechub_testing database.
 */
class Stage43TrueConcurrencyTest extends TestCase
{
    protected User $owner;
    protected User $sales;
    protected Category $category;
    protected Product $product;
    protected Inventory $inventory;

    protected function setUp(): void
    {
        parent::setUp();

        // Enforce strict test database isolation
        $dbName = DB::connection()->getDatabaseName();
        $this->assertEquals('asatechub_testing', $dbName, 'Concurrency tests must run strictly against asatechub_testing.');

        $this->cleanupSyntheticRecords();

        $ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Business Owner']);
        $salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales', 'description' => 'Sales Staff']);

        $this->owner = User::create([
            'name' => 'Concurrency Owner',
            'email' => 'concurrency.owner@asatechub.test',
            'password' => bcrypt('password123'),
            'role_id' => $ownerRole->id,
            'is_active' => true,
        ]);

        $this->sales = User::create([
            'name' => 'Concurrency Sales',
            'email' => 'concurrency.sales@asatechub.test',
            'password' => bcrypt('password123'),
            'role_id' => $salesRole->id,
            'is_active' => true,
        ]);

        $this->category = Category::create([
            'name' => 'Concurrency Category',
            'slug' => 'concurrency-cat-' . uniqid(),
            'is_active' => true,
            'display_order' => 1,
        ]);

        $this->product = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Concurrency Test Laptop',
            'slug' => 'concurrency-laptop-' . uniqid(),
            'sku' => 'CONC-' . rand(1000, 9999),
            'brand' => 'HP',
            'model' => 'ProBook 440',
            'condition' => 'brand_new',
            'spec_summary' => 'Core i7, 16GB RAM, 512GB SSD',
            'specifications' => ['ram' => '16GB', 'storage' => '512GB SSD'],
            'base_price_kobo' => 50000000,
            'cost_price_kobo' => 45000000,
            'is_published' => true,
            'is_archived' => false,
        ]);

        $this->inventory = Inventory::create([
            'product_id' => $this->product->id,
            'on_hand' => 20,
            'reserved' => 2,
            'low_stock_threshold' => 5,
            'movement_version' => 1,
        ]);

        InventoryMovement::create([
            'product_id' => $this->product->id,
            'movement_type' => 'physical',
            'inventory_version' => 1,
            'delta_on_hand' => 20,
            'delta_reserved' => 0,
            'before_on_hand' => 0,
            'after_on_hand' => 20,
            'before_reserved' => 0,
            'after_reserved' => 0,
            'reason' => 'restock',
            'reference_id' => 'INIT-TEST',
            'staff_id' => $this->owner->id,
            'notes' => 'Initial test stock',
        ]);
    }

    protected function tearDown(): void
    {
        $this->cleanupSyntheticRecords();
        parent::tearDown();
    }

    protected function cleanupSyntheticRecords(): void
    {
        $testProducts = Product::where('slug', 'like', 'concurrency-laptop-%')->get();
        if ($testProducts->isNotEmpty()) {
            $productIds = $testProducts->pluck('id')->all();
            StockCountItem::whereIn('product_id', $productIds)->delete();
            StockCount::where('count_reference', 'like', 'STK-2026-RACE%')->delete();
            StockIn::whereIn('product_id', $productIds)->delete();
            DB::table('inventory_movements')->whereIn('product_id', $productIds)->delete();
            Inventory::whereIn('product_id', $productIds)->delete();
            Product::whereIn('id', $productIds)->delete();
        }
        Category::where('slug', 'like', 'concurrency-cat-%')->delete();
        User::where('email', 'like', 'concurrency.%@asatechub.test')->delete();
    }

    /**
     * Test Case 1: Two Owner approvals of the same pending restock race simultaneously.
     * Verifies that row locking prevents double-crediting physical stock.
     */
    public function test_two_concurrent_owner_approvals_of_same_restock_resolve_idempotently(): void
    {
        $stockIn = StockIn::create([
            'reference' => 'REC-2026-RACE01',
            'product_id' => $this->product->id,
            'quantity_received' => 10,
            'supplier_name' => 'Concurrent Supplier Ltd',
            'delivery_reference' => 'DEL-RACE-01',
            'status' => StockIn::STATUS_PENDING_APPROVAL,
            'created_by_staff_id' => $this->sales->id,
        ]);

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
        $ownerId = $this->owner->id;
        $stockInId = $stockIn->id;

        $scriptContent = <<<PHP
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

try {
    \$owner = App\Models\User::findOrFail({$ownerId});
    \$stockIn = App\Models\StockIn::findOrFail({$stockInId});
    \$svc = app(App\Services\PhysicalInventoryService::class);
    \$approved = \$svc->approveRestock(\$owner, \$stockIn, 'Concurrent approval test');
    echo "STATUS:SUCCESS:STOCKIN:" . \$approved->id;
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        $tempWorker = tempnam(sys_get_temp_dir(), 'race_restock_app_') . '.php';
        file_put_contents($tempWorker, $scriptContent);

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
        fclose($pipesA[0]); fclose($pipesA[1]); fclose($pipesA[2]);
        proc_close($procA);

        $outB = stream_get_contents($pipesB[1]);
        $errB = stream_get_contents($pipesB[2]);
        fclose($pipesB[0]); fclose($pipesB[1]); fclose($pipesB[2]);
        proc_close($procB);

        if (file_exists($tempWorker)) {
            @unlink($tempWorker);
        }

        $results = [$outA, $outB];
        $successes = array_filter($results, fn ($r) => str_contains($r, 'STATUS:SUCCESS'));
        $rejections = array_filter($results, fn ($r) => str_contains($r, 'STATUS:REJECTED'));

        $this->assertCount(1, $successes, "Expected exactly 1 process to succeed. ProcA=[{$outA}] ProcB=[{$outB}]");
        $this->assertCount(1, $rejections, "Expected exactly 1 process to be rejected. ProcA=[{$outA}] ProcB=[{$outB}]");

        // Verify inventory balance: exactly +10 credited (20 -> 30, never 40)
        $freshInv = $this->inventory->fresh();
        $this->assertEquals(30, $freshInv->on_hand, 'On-hand must be credited exactly once (+10) without double credit.');
        $this->assertEquals(2, $freshInv->movement_version, 'Movement version must advance by exactly 1.');

        // Verify movements count: exactly 1 new movement for this receipt
        $movements = InventoryMovement::where('product_id', $this->product->id)
            ->where('reference_id', 'REC-2026-RACE01')
            ->get();
        $this->assertCount(1, $movements, 'Exactly one physical restock movement must be recorded.');

        // Verify StockIn status is approved
        $freshStockIn = $stockIn->fresh();
        $this->assertEquals(StockIn::STATUS_APPROVED, $freshStockIn->status);
    }

    /**
     * Test Case 2: Restock approval racing against restock rejection.
     * Verifies mutual exclusion and consistent terminal status.
     */
    public function test_concurrent_restock_approval_racing_with_rejection_resolves_mutually_exclusive(): void
    {
        $stockIn = StockIn::create([
            'reference' => 'REC-2026-RACE02',
            'product_id' => $this->product->id,
            'quantity_received' => 7,
            'supplier_name' => 'Race Supplier B',
            'status' => StockIn::STATUS_PENDING_APPROVAL,
            'created_by_staff_id' => $this->sales->id,
        ]);

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
        $ownerId = $this->owner->id;
        $stockInId = $stockIn->id;

        $workerApproveContent = <<<PHP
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

try {
    \$owner = App\Models\User::findOrFail({$ownerId});
    \$stockIn = App\Models\StockIn::findOrFail({$stockInId});
    \$svc = app(App\Services\PhysicalInventoryService::class);
    \$approved = \$svc->approveRestock(\$owner, \$stockIn, 'Approval win');
    echo "STATUS:SUCCESS:APPROVE";
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:APPROVE:" . \$t->getMessage();
}
PHP;

        $workerRejectContent = <<<PHP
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

try {
    \$owner = App\Models\User::findOrFail({$ownerId});
    \$stockIn = App\Models\StockIn::findOrFail({$stockInId});
    \$svc = app(App\Services\PhysicalInventoryService::class);
    \$rejected = \$svc->rejectRestock(\$owner, \$stockIn, 'Damaged carton rejection');
    echo "STATUS:SUCCESS:REJECT";
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:REJECT:" . \$t->getMessage();
}
PHP;

        $workerApp = tempnam(sys_get_temp_dir(), 'race_app_') . '.php';
        $workerRej = tempnam(sys_get_temp_dir(), 'race_rej_') . '.php';
        file_put_contents($workerApp, $workerApproveContent);
        file_put_contents($workerRej, $workerRejectContent);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $procApp = proc_open('php ' . escapeshellarg($workerApp), $descriptors, $pipesApp, base_path());
        $procRej = proc_open('php ' . escapeshellarg($workerRej), $descriptors, $pipesRej, base_path());

        $outApp = stream_get_contents($pipesApp[1]);
        fclose($pipesApp[0]); fclose($pipesApp[1]); fclose($pipesApp[2]);
        proc_close($procApp);

        $outRej = stream_get_contents($pipesRej[1]);
        fclose($pipesRej[0]); fclose($pipesRej[1]); fclose($pipesRej[2]);
        proc_close($procRej);

        if (file_exists($workerApp)) { @unlink($workerApp); }
        if (file_exists($workerRej)) { @unlink($workerRej); }

        $results = [$outApp, $outRej];
        $successes = array_filter($results, fn ($r) => str_contains($r, 'STATUS:SUCCESS'));
        $rejections = array_filter($results, fn ($r) => str_contains($r, 'STATUS:REJECTED'));

        $this->assertCount(1, $successes, "Expected exactly 1 action to succeed. App=[{$outApp}] Rej=[{$outRej}]");
        $this->assertCount(1, $rejections, "Expected exactly 1 action to fail. App=[{$outApp}] Rej=[{$outRej}]");

        $freshStockIn = $stockIn->fresh();
        $freshInv = $this->inventory->fresh();

        if (str_contains($outApp, 'STATUS:SUCCESS')) {
            $this->assertEquals(StockIn::STATUS_APPROVED, $freshStockIn->status);
            $this->assertEquals(27, $freshInv->on_hand, 'On-hand must be credited +7 when approve won.');
        } else {
            $this->assertEquals(StockIn::STATUS_REJECTED, $freshStockIn->status);
            $this->assertEquals(20, $freshInv->on_hand, 'On-hand must remain untouched (20) when reject won.');
        }
    }

    /**
     * Test Case 3: Two concurrent Owner approvals of the same submitted stock count.
     * Verifies that atomic row locks prevent duplicate reconciliation movements.
     */
    public function test_two_concurrent_stock_count_approvals_resolve_idempotently(): void
    {
        $count = StockCount::create([
            'count_reference' => 'STK-2026-RACE03',
            'status' => StockCount::STATUS_SUBMITTED,
            'created_by_staff_id' => $this->sales->id,
            'submitted_at' => now(),
        ]);

        StockCountItem::create([
            'stock_count_id' => $count->id,
            'product_id' => $this->product->id,
            'snapshot_on_hand' => 20,
            'snapshot_reserved' => 2,
            'snapshot_version' => 1,
            'snapshot_captured_at' => now()->subMinute(),
            'counted_quantity' => 24,
            'difference' => 4,
            'reason_code' => 'stocktake_correction',
        ]);

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
        $ownerId = $this->owner->id;
        $countId = $count->id;

        $scriptContent = <<<PHP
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

try {
    \$owner = App\Models\User::findOrFail({$ownerId});
    \$stockCount = App\Models\StockCount::findOrFail({$countId});
    \$svc = app(App\Services\StockCountService::class);
    \$approved = \$svc->approveCount(\$owner, \$stockCount, 'Concurrent count approval test');
    echo "STATUS:SUCCESS:COUNT:" . \$approved->id;
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        $tempWorker = tempnam(sys_get_temp_dir(), 'race_cnt_app_') . '.php';
        file_put_contents($tempWorker, $scriptContent);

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
        fclose($pipesA[0]); fclose($pipesA[1]); fclose($pipesA[2]);
        proc_close($procA);

        $outB = stream_get_contents($pipesB[1]);
        fclose($pipesB[0]); fclose($pipesB[1]); fclose($pipesB[2]);
        proc_close($procB);

        if (file_exists($tempWorker)) { @unlink($tempWorker); }

        $results = [$outA, $outB];
        $successes = array_filter($results, fn ($r) => str_contains($r, 'STATUS:SUCCESS'));
        $rejections = array_filter($results, fn ($r) => str_contains($r, 'STATUS:REJECTED'));

        $this->assertCount(1, $successes, "Expected exactly 1 process to succeed. ProcA=[{$outA}] ProcB=[{$outB}]");
        $this->assertCount(1, $rejections, "Expected exactly 1 process to be rejected. ProcA=[{$outA}] ProcB=[{$outB}]");

        // Verify reconciled stock: 20 -> 24 (+4 difference), NOT 28 (+8)
        $freshInv = $this->inventory->fresh();
        $this->assertEquals(24, $freshInv->on_hand, 'On-hand must reconcile to 24 without double-adjustment.');
        $this->assertEquals(2, $freshInv->movement_version, 'Movement version must advance by exactly 1.');

        // Verify exactly one reconciliation movement
        $movements = InventoryMovement::where('product_id', $this->product->id)
            ->where('reference_id', 'STK-2026-RACE03')
            ->get();
        $this->assertCount(1, $movements, 'Exactly one reconciliation movement must be posted.');

        $this->assertEquals(StockCount::STATUS_APPROVED, $count->fresh()->status);
    }

    /**
     * Test Case 4: Stock count approval racing against rejection.
     * Verifies mutual exclusion and prevents reconciliation on rejection win.
     */
    public function test_concurrent_stock_count_approval_racing_with_rejection_resolves_mutually_exclusive(): void
    {
        $count = StockCount::create([
            'count_reference' => 'STK-2026-RACE04',
            'status' => StockCount::STATUS_SUBMITTED,
            'created_by_staff_id' => $this->sales->id,
            'submitted_at' => now(),
        ]);

        StockCountItem::create([
            'stock_count_id' => $count->id,
            'product_id' => $this->product->id,
            'snapshot_on_hand' => 20,
            'snapshot_reserved' => 2,
            'snapshot_version' => 1,
            'snapshot_captured_at' => now()->subMinute(),
            'counted_quantity' => 23,
            'difference' => 3,
            'reason_code' => 'stocktake_correction',
        ]);

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
        $ownerId = $this->owner->id;
        $countId = $count->id;

        $workerAppContent = <<<PHP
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

try {
    \$owner = App\Models\User::findOrFail({$ownerId});
    \$stockCount = App\Models\StockCount::findOrFail({$countId});
    \$svc = app(App\Services\StockCountService::class);
    \$approved = \$svc->approveCount(\$owner, \$stockCount, 'Approval race win');
    echo "STATUS:SUCCESS:APPROVE";
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:APPROVE:" . \$t->getMessage();
}
PHP;

        $workerRejContent = <<<PHP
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

try {
    \$owner = App\Models\User::findOrFail({$ownerId});
    \$stockCount = App\Models\StockCount::findOrFail({$countId});
    \$svc = app(App\Services\StockCountService::class);
    \$rejected = \$svc->rejectCount(\$owner, \$stockCount, 'Counting error spotted');
    echo "STATUS:SUCCESS:REJECT";
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:REJECT:" . \$t->getMessage();
}
PHP;

        $workerApp = tempnam(sys_get_temp_dir(), 'race_cnt_app_') . '.php';
        $workerRej = tempnam(sys_get_temp_dir(), 'race_cnt_rej_') . '.php';
        file_put_contents($workerApp, $workerAppContent);
        file_put_contents($workerRej, $workerRejContent);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $procApp = proc_open('php ' . escapeshellarg($workerApp), $descriptors, $pipesApp, base_path());
        $procRej = proc_open('php ' . escapeshellarg($workerRej), $descriptors, $pipesRej, base_path());

        $outApp = stream_get_contents($pipesApp[1]);
        fclose($pipesApp[0]); fclose($pipesApp[1]); fclose($pipesApp[2]);
        proc_close($procApp);

        $outRej = stream_get_contents($pipesRej[1]);
        fclose($pipesRej[0]); fclose($pipesRej[1]); fclose($pipesRej[2]);
        proc_close($procRej);

        if (file_exists($workerApp)) { @unlink($workerApp); }
        if (file_exists($workerRej)) { @unlink($workerRej); }

        $results = [$outApp, $outRej];
        $successes = array_filter($results, fn ($r) => str_contains($r, 'STATUS:SUCCESS'));
        $rejections = array_filter($results, fn ($r) => str_contains($r, 'STATUS:REJECTED'));

        $this->assertCount(1, $successes, "Expected exactly 1 process to succeed. App=[{$outApp}] Rej=[{$outRej}]");
        $this->assertCount(1, $rejections, "Expected exactly 1 process to fail. App=[{$outApp}] Rej=[{$outRej}]");

        $freshCount = $count->fresh();
        $freshInv = $this->inventory->fresh();

        if (str_contains($outApp, 'STATUS:SUCCESS')) {
            $this->assertEquals(StockCount::STATUS_APPROVED, $freshCount->status);
            $this->assertEquals(23, $freshInv->on_hand, 'On-hand must reconcile to 23 when approve won.');
        } else {
            $this->assertEquals(StockCount::STATUS_REJECTED, $freshCount->status);
            $this->assertEquals(20, $freshInv->on_hand, 'On-hand must remain untouched (20) when reject won.');
        }
    }
}

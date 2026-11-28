<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Phase 5 — Stage 5.1 Address Default Concurrency Proof
 *
 * Spawns concurrent OS PHP processes against asatechub_testing to verify that
 * simultaneous createAddress(..., is_default: true) and setDefault() calls for
 * the same customer serialize cleanly via parent User row lock (lockForUpdate)
 * and never leave >1 default address.
 */
class Phase5Stage51AddressConcurrencyTest extends TestCase
{
    private const CONCURRENCY_EMAIL = 'stage51.conc.customer@asatechub.test';

    protected function setUp(): void
    {
        parent::setUp();

        $dbName = DB::connection()->getDatabaseName();
        $this->assertEquals('asatechub_testing', $dbName, 'Concurrency tests must execute strictly against asatechub_testing.');

        $this->cleanupSyntheticCustomer();
    }

    protected function tearDown(): void
    {
        $this->cleanupSyntheticCustomer();

        parent::tearDown();
    }

    protected function cleanupSyntheticCustomer(): void
    {
        $users = User::where('email', self::CONCURRENCY_EMAIL)->get();
        foreach ($users as $user) {
            DB::table('audit_logs')->where('user_id', $user->id)->delete();
            DB::table('customer_addresses')->where('user_id', $user->id)->delete();
            $user->delete();
        }
    }

    public function test_concurrent_default_address_creation_leaves_exactly_one_default(): void
    {
        $customer = User::create([
            'name' => 'Stage51 Concurrency Customer',
            'email' => self::CONCURRENCY_EMAIL,
            'phone' => '08031234567',
            'password' => Hash::make('ConcurrencyPass123!'),
            'role_id' => null,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
        $customerId = $customer->id;

        $makeWorker = static function (string $label, string $address, string $phone) use ($basePath, $dbDatabase, $customerId): string {
            return <<<PHP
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

config(['database.connections.mysql.database' => '{$dbDatabase}']);
Illuminate\Support\Facades\DB::purge('mysql');
Illuminate\Support\Facades\DB::reconnect('mysql');

try {
    \$user = App\Models\User::findOrFail({$customerId});
    \$svc = app(App\Services\CustomerAddressService::class);
    \$created = \$svc->createAddress(\$user, [
        'label' => '{$label}',
        'full_address' => '{$address}',
        'delivery_phone' => '{$phone}',
        'city' => 'Kaduna',
        'state' => 'Kaduna State',
        'is_default' => true,
    ]);
    echo "STATUS:SUCCESS:ID:" . \$created->id;
} catch (\Throwable \$e) {
    echo "STATUS:ERROR:" . \$e->getMessage();
}
PHP;
        };

        $fileA = tempnam(sys_get_temp_dir(), 's51_addr_create_a_') . '.php';
        $fileB = tempnam(sys_get_temp_dir(), 's51_addr_create_b_') . '.php';
        file_put_contents($fileA, $makeWorker('Home Concurrent A', 'Plot 101 Barnawa Road, Kaduna', '08031110001'));
        file_put_contents($fileB, $makeWorker('Office Concurrent B', 'Suite 202 Kachia Road, Kaduna', '08031110002'));

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $procA = proc_open('php ' . escapeshellarg($fileA), $descriptors, $pipesA, base_path());
        $procB = proc_open('php ' . escapeshellarg($fileB), $descriptors, $pipesB, base_path());

        $outA = stream_get_contents($pipesA[1]);
        $errA = stream_get_contents($pipesA[2]);
        fclose($pipesA[0]); fclose($pipesA[1]); fclose($pipesA[2]);
        proc_close($procA);

        $outB = stream_get_contents($pipesB[1]);
        $errB = stream_get_contents($pipesB[2]);
        fclose($pipesB[0]); fclose($pipesB[1]); fclose($pipesB[2]);
        proc_close($procB);

        @unlink($fileA);
        @unlink($fileB);

        $this->assertStringContainsString('STATUS:SUCCESS:ID:', $outA, "Worker A failed: Out=[{$outA}] Err=[{$errA}]");
        $this->assertStringContainsString('STATUS:SUCCESS:ID:', $outB, "Worker B failed: Out=[{$outB}] Err=[{$errB}]");

        $allAddresses = CustomerAddress::where('user_id', $customer->id)->get();
        $this->assertCount(2, $allAddresses, 'Both concurrent creations must persist cleanly without lock deadlock.');
        $this->assertSame(
            1,
            $allAddresses->where('is_default', true)->count(),
            'Exactly one default address invariant must hold after concurrent default-address creations.'
        );
    }

    public function test_concurrent_set_default_race_leaves_exactly_one_default(): void
    {
        $customer = User::create([
            'name' => 'Stage51 SetDefault Race Customer',
            'email' => self::CONCURRENCY_EMAIL,
            'phone' => '08031234567',
            'password' => Hash::make('ConcurrencyPass123!'),
            'role_id' => null,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $addrA = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Address A',
            'full_address' => '11 Independence Way, Kaduna',
            'delivery_phone' => '08031110011',
            'city' => 'Kaduna',
            'state' => 'Kaduna State',
            'is_default' => true,
        ]);

        $addrB = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Address B',
            'full_address' => '22 Sultan Bello Road, Kaduna',
            'delivery_phone' => '08031110022',
            'city' => 'Kaduna',
            'state' => 'Kaduna State',
            'is_default' => false,
        ]);

        $addrC = CustomerAddress::create([
            'user_id' => $customer->id,
            'label' => 'Address C',
            'full_address' => '33 Tafawa Balewa Way, Kaduna',
            'delivery_phone' => '08031110033',
            'city' => 'Kaduna',
            'state' => 'Kaduna State',
            'is_default' => false,
        ]);

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
        $customerId = $customer->id;

        $makeSetWorker = static function (int $targetAddressId) use ($basePath, $dbDatabase, $customerId): string {
            return <<<PHP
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

config(['database.connections.mysql.database' => '{$dbDatabase}']);
Illuminate\Support\Facades\DB::purge('mysql');
Illuminate\Support\Facades\DB::reconnect('mysql');

try {
    \$user = App\Models\User::findOrFail({$customerId});
    \$addr = App\Models\CustomerAddress::findOrFail({$targetAddressId});
    \$svc = app(App\Services\CustomerAddressService::class);
    \$updated = \$svc->setDefault(\$user, \$addr);
    echo "STATUS:SUCCESS:DEFAULT:" . \$updated->id;
} catch (\Throwable \$e) {
    echo "STATUS:ERROR:" . \$e->getMessage();
}
PHP;
        };

        $fileB = tempnam(sys_get_temp_dir(), 's51_set_b_') . '.php';
        $fileC = tempnam(sys_get_temp_dir(), 's51_set_c_') . '.php';
        file_put_contents($fileB, $makeSetWorker($addrB->id));
        file_put_contents($fileC, $makeSetWorker($addrC->id));

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $procB = proc_open('php ' . escapeshellarg($fileB), $descriptors, $pipesB, base_path());
        $procC = proc_open('php ' . escapeshellarg($fileC), $descriptors, $pipesC, base_path());

        $outB = stream_get_contents($pipesB[1]);
        $errB = stream_get_contents($pipesB[2]);
        fclose($pipesB[0]); fclose($pipesB[1]); fclose($pipesB[2]);
        proc_close($procB);

        $outC = stream_get_contents($pipesC[1]);
        $errC = stream_get_contents($pipesC[2]);
        fclose($pipesC[0]); fclose($pipesC[1]); fclose($pipesC[2]);
        proc_close($procC);

        @unlink($fileB);
        @unlink($fileC);

        $this->assertStringContainsString('STATUS:SUCCESS:DEFAULT:', $outB, "Worker B failed: Out=[{$outB}] Err=[{$errB}]");
        $this->assertStringContainsString('STATUS:SUCCESS:DEFAULT:', $outC, "Worker C failed: Out=[{$outC}] Err=[{$errC}]");

        $freshDefaults = CustomerAddress::where('user_id', $customer->id)
            ->where('is_default', true)
            ->pluck('id')
            ->all();

        $this->assertCount(1, $freshDefaults, 'Concurrent setDefault calls must leave exactly one default address.');
        $this->assertContains($freshDefaults[0], [$addrB->id, $addrC->id]);
    }
}

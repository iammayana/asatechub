<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\ServiceReferenceSequence;
use App\Support\ReferenceGenerator;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class ServiceReferenceGeneratorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Enforce strictly testing database connection
        $dbName = DB::connection()->getDatabaseName();
        $this->assertEquals('asatechub_testing', $dbName, 'Reference generator tests must execute strictly against asatechub_testing.');

        // Clean up test years
        ServiceReferenceSequence::where('year', '>=', 2030)->delete();
    }

    protected function tearDown(): void
    {
        ServiceReferenceSequence::where('year', '>=', 2030)->delete();

        parent::tearDown();
    }

    public function test_it_atomically_allocates_sequential_service_references(): void
    {
        $testYear = 2030;

        $ref1 = DB::transaction(fn () => ReferenceGenerator::allocateServiceReference($testYear));
        $ref2 = DB::transaction(fn () => ReferenceGenerator::allocateServiceReference($testYear));
        $ref3 = DB::transaction(fn () => ReferenceGenerator::allocateServiceReference($testYear));

        $this->assertSame('SRV-2030-0001', $ref1);
        $this->assertSame('SRV-2030-0002', $ref2);
        $this->assertSame('SRV-2030-0003', $ref3);

        $sequenceRow = ServiceReferenceSequence::where('year', $testYear)->first();
        $this->assertNotNull($sequenceRow);
        $this->assertSame(3, $sequenceRow->last_sequence);
    }

    public function test_first_of_year_initialization_starts_cleanly(): void
    {
        $newYear = 2035;
        $this->assertNull(ServiceReferenceSequence::where('year', $newYear)->first());

        $ref = DB::transaction(fn () => ReferenceGenerator::allocateServiceReference($newYear));

        $this->assertSame('SRV-2035-0001', $ref);

        $row = ServiceReferenceSequence::where('year', $newYear)->first();
        $this->assertNotNull($row);
        $this->assertSame(1, $row->last_sequence);
    }

    public function test_year_namespaces_are_completely_isolated(): void
    {
        $yearA = 2040;
        $yearB = 2041;

        $refA1 = DB::transaction(fn () => ReferenceGenerator::allocateServiceReference($yearA));
        $refA2 = DB::transaction(fn () => ReferenceGenerator::allocateServiceReference($yearA));

        $refB1 = DB::transaction(fn () => ReferenceGenerator::allocateServiceReference($yearB));

        $this->assertSame('SRV-2040-0001', $refA1);
        $this->assertSame('SRV-2040-0002', $refA2);
        $this->assertSame('SRV-2041-0001', $refB1);
    }

    public function test_validation_strictly_enforces_service_reference_namespace(): void
    {
        $this->assertTrue(ReferenceGenerator::validate('SRV-2026-0001', ReferenceGenerator::PREFIX_SERVICE));
        $this->assertTrue(ReferenceGenerator::validate('SRV-2026-99999', ReferenceGenerator::PREFIX_SERVICE));

        $this->assertFalse(ReferenceGenerator::validate('ASH-2026-0001', ReferenceGenerator::PREFIX_SERVICE));
        $this->assertFalse(ReferenceGenerator::validate('QTE-2026-0001', ReferenceGenerator::PREFIX_SERVICE));
        $this->assertFalse(ReferenceGenerator::validate('RFD-2026-0001', ReferenceGenerator::PREFIX_SERVICE));
        $this->assertFalse(ReferenceGenerator::validate('INVALID-REF', ReferenceGenerator::PREFIX_SERVICE));
    }

    public function test_simulation_of_twenty_sequential_allocations_produces_contiguous_sequence(): void
    {
        $testYear = 2045;
        $allocated = [];

        for ($i = 1; $i <= 20; $i++) {
            $allocated[] = DB::transaction(fn () => ReferenceGenerator::allocateServiceReference($testYear));
        }

        $this->assertCount(20, array_unique($allocated));
        $this->assertSame('SRV-2045-0001', $allocated[0]);
        $this->assertSame('SRV-2045-0020', $allocated[19]);
    }

    /**
     * EMPIRICAL CONCURRENCY PROOF:
     * Spawns 4 independent OS child processes connecting via independent MySQL connections.
     * All 4 simultaneously compete to allocate the first-of-year references for year 2075.
     * Guaranteed by InnoDB pessimistic row locking: contiguous, zero collisions, zero gaps.
     */
    public function test_multi_process_concurrency_across_parallel_operating_system_workers(): void
    {
        $testYear = 2075;
        ServiceReferenceSequence::where('year', $testYear)->delete();

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));

        $workerScript = tempnam(sys_get_temp_dir(), 'srv_ref_worker_') . '.php';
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

config(['database.connections.mysql.database' => '{$dbDatabase}']);
Illuminate\Support\Facades\DB::purge('mysql');
Illuminate\Support\Facades\DB::reconnect('mysql');

\$year = (int) \$argv[1];
\$workerId = \$argv[2];
\$count = (int) \$argv[3];

\$results = [];
try {
    for (\$i = 0; \$i < \$count; \$i++) {
        \$ref = Illuminate\Support\Facades\DB::transaction(function () use (\$year) {
            return \App\Support\ReferenceGenerator::allocateServiceReference(\$year);
        }, 5);
        \$results[] = \$ref;
        usleep(random_int(1000, 4000));
    }
    echo "WORKER:{\$workerId}:SUCCESS:" . implode(',', \$results);
} catch (\Throwable \$e) {
    echo "WORKER:{\$workerId}:ERROR:" . \$e->getMessage();
}
PHP;
        file_put_contents($workerScript, $scriptContent);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $numWorkers = 4;
        $allocationsPerWorker = 5;
        $processes = [];
        $pipes = [];

        // Launch all 4 processes concurrently
        for ($w = 1; $w <= $numWorkers; $w++) {
            $cmd = 'php ' . escapeshellarg($workerScript) . " {$testYear} {$w} {$allocationsPerWorker}";
            $processes[$w] = proc_open($cmd, $descriptors, $pipes[$w], base_path());
            $this->assertIsResource($processes[$w], "Failed to spawn worker process {$w}");
        }

        $allAllocated = [];
        for ($w = 1; $w <= $numWorkers; $w++) {
            $out = stream_get_contents($pipes[$w][1]);
            $err = stream_get_contents($pipes[$w][2]);
            fclose($pipes[$w][0]);
            fclose($pipes[$w][1]);
            fclose($pipes[$w][2]);
            proc_close($processes[$w]);

            $this->assertStringContainsString("WORKER:{$w}:SUCCESS:", $out, "Worker {$w} encountered error: Out=[{$out}] Err=[{$err}]");
            if (preg_match('/WORKER:\d+:SUCCESS:(.+)$/', trim($out), $m)) {
                $refs = explode(',', $m[1]);
                $allAllocated = array_merge($allAllocated, $refs);
            }
        }

        if (file_exists($workerScript)) {
            @unlink($workerScript);
        }

        $totalExpected = $numWorkers * $allocationsPerWorker;
        $this->assertCount($totalExpected, $allAllocated, "Expected {$totalExpected} total references allocated.");

        // Uniqueness invariant
        $uniqueRefs = array_unique($allAllocated);
        $this->assertCount($totalExpected, $uniqueRefs, "Duplicate service reference detected during concurrent multi-process execution!");

        // Contiguity invariant
        sort($allAllocated);
        $expectedSequence = [];
        for ($i = 1; $i <= $totalExpected; $i++) {
            $expectedSequence[] = sprintf('SRV-%04d-%04d', $testYear, $i);
        }
        $this->assertSame($expectedSequence, $allAllocated, "Allocated sequence contains gaps or out-of-order increments.");

        // Database final state verification
        $row = ServiceReferenceSequence::where('year', $testYear)->first();
        $this->assertNotNull($row);
        $this->assertSame($totalExpected, $row->last_sequence);
    }

    /**
     * EMPIRICAL TRANSACTION ROLLBACK PROOF:
     * Verifies that if a transaction allocates a sequence counter but rolls back,
     * the sequence counter reverts in MySQL, preventing burnt/leaked reference numbers or gaps.
     */
    public function test_transaction_rollback_reverts_sequence_advancement_preventing_leaks_or_gaps(): void
    {
        $testYear = 2076;
        ServiceReferenceSequence::where('year', $testYear)->delete();

        // 1. Transaction 1: Allocates reference on fresh year but encounters failure and rolls back
        try {
            DB::transaction(function () use ($testYear) {
                $ref = ReferenceGenerator::allocateServiceReference($testYear);
                $this->assertSame("SRV-{$testYear}-0001", $ref);
                throw new RuntimeException("Simulated post-allocation booking validation failure");
            });
        } catch (RuntimeException $e) {
            // Expected
        }

        // Row should have rolled back
        $rowAfterRollback = ServiceReferenceSequence::where('year', $testYear)->first();
        $this->assertNull($rowAfterRollback, "Uncommitted first-of-year sequence row was not rolled back.");

        // 2. Transaction 2: Fresh transaction allocating next reference
        $ref2 = DB::transaction(fn () => ReferenceGenerator::allocateServiceReference($testYear));
        $this->assertSame("SRV-{$testYear}-0001", $ref2, "Sequence number was leaked by the failed transaction.");

        // 3. Test rollback on an existing sequence row
        // Pre-condition: Advance sequence to 5
        for ($i = 2; $i <= 5; $i++) {
            DB::transaction(fn () => ReferenceGenerator::allocateServiceReference($testYear));
        }
        $rowPre = ServiceReferenceSequence::where('year', $testYear)->first();
        $this->assertSame(5, $rowPre->last_sequence);

        // Transaction 3: Attempts to allocate #6 but rolls back
        try {
            DB::transaction(function () use ($testYear) {
                $ref = ReferenceGenerator::allocateServiceReference($testYear);
                $this->assertSame("SRV-{$testYear}-0006", $ref);
                throw new RuntimeException("Simulated second failure");
            });
        } catch (RuntimeException $e) {
            // Expected
        }

        $rowPostFailed = ServiceReferenceSequence::where('year', $testYear)->first();
        $this->assertSame(5, $rowPostFailed->last_sequence, "Row sequence counter was not reverted upon transaction rollback.");

        // Transaction 4: Successfully allocates #6
        $ref4 = DB::transaction(fn () => ReferenceGenerator::allocateServiceReference($testYear));
        $this->assertSame("SRV-{$testYear}-0006", $ref4);

        $rowFinal = ServiceReferenceSequence::where('year', $testYear)->first();
        $this->assertSame(6, $rowFinal->last_sequence);
    }
}

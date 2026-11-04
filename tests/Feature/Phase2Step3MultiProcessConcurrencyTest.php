<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class Phase2Step3MultiProcessConcurrencyTest extends TestCase
{
    protected Role $ownerRole;
    protected Role $salesRole;

    protected function setUp(): void
    {
        parent::setUp();

        // P1 Isolation: Ensure tests execute strictly against asatechub_testing, never asatechub_dev
        $dbName = DB::connection()->getDatabaseName();
        $this->assertEquals('asatechub_testing', $dbName, 'Concurrency tests must run strictly against asatechub_testing.');

        $this->ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Business Owner']);
        $this->salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales', 'description' => 'Sales Staff']);

        // Clean up synthetic test records only and ensure baseline accounts remain active
        User::where('email', 'owner@asatechub.local')->update(['is_active' => true]);
        User::where('email', 'sales@asatechub.local')->update(['is_active' => true]);
        User::where('email', 'technician@asatechub.local')->update(['is_active' => true]);
        StaffInvitation::where('email_normalized', 'like', '%@asatechub.test')->delete();
        User::where('email', 'like', '%@asatechub.test')->delete();
    }

    protected function tearDown(): void
    {
        // Restore standard baseline accounts
        User::where('email', 'owner@asatechub.local')->update(['is_active' => true]);
        User::where('email', 'sales@asatechub.local')->update(['is_active' => true]);
        User::where('email', 'technician@asatechub.local')->update(['is_active' => true]);

        // Clean up test race users
        StaffInvitation::where('email_normalized', 'like', '%@asatechub.test')->delete();
        User::where('email', 'like', '%@asatechub.test')->delete();

        parent::tearDown();
    }

    /**
     * Empirical Proof: Two independent operating-system processes competing to accept
     * the exact same invitation token simultaneously.
     * Guaranteed by pessimistic lock: exactly 1 wins, exactly 1 is rejected.
     */
    public function test_parallel_os_processes_competing_to_accept_same_invitation(): void
    {
        // 1. Create a dedicated Owner and an invitation in testing database
        $invitingOwner = User::firstOrCreate(
            ['email' => 'concurrency.owner@asatechub.test'],
            [
                'name' => 'Concurrency Owner',
                'role_id' => $this->ownerRole->id,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $email = 'race.invited.staff@asatechub.test';

        // Clean up any previous test artifacts
        StaffInvitation::where('email_normalized', $email)->delete();
        User::where('email', $email)->delete();

        $invitation = StaffInvitation::create([
            'name' => 'Race Condition Staff',
            'email' => $email,
            'email_normalized' => $email,
            'role_id' => $this->salesRole->id,
            'token_hash' => $tokenHash,
            'invited_by_staff_id' => $invitingOwner->id,
            'expires_at' => now()->addHours(72),
        ]);

        $this->assertTrue($invitation->isPending());

        // 2. Write worker script to a temporary file with explicit asatechub_testing database connection
        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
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
    \$svc = app(App\Services\StaffAdministrationService::class);
    \$u = \$svc->acceptInvitation('{$rawToken}', [
        'password' => 'RacePass12345!',
        'password_confirmation' => 'RacePass12345!'
    ]);
    echo "STATUS:SUCCESS:USER:" . \$u->id;
} catch (\Illuminate\Validation\ValidationException \$e) {
    echo "STATUS:REJECTED:VALIDATION:" . implode(';', array_merge(...array_values(\$e->errors())));
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        $tempWorker = tempnam(sys_get_temp_dir(), 'race_inv_') . '.php';
        file_put_contents($tempWorker, $scriptContent);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        // 3. Launch Process A and Process B simultaneously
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

        $results = [$outA, $outB];
        $successes = array_filter($results, fn ($r) => str_contains($r, 'STATUS:SUCCESS'));
        $rejections = array_filter($results, fn ($r) => str_contains($r, 'STATUS:REJECTED'));

        // EMPIRICAL VERIFICATION: Exactly 1 success, exactly 1 rejection
        $this->assertCount(1, $successes, "Expected exactly 1 process to succeed. Outputs: ProcA=[{$outA}] ErrA=[{$errA}], ProcB=[{$outB}] ErrB=[{$errB}]");
        $this->assertCount(1, $rejections, "Expected exactly 1 process to be rejected. Outputs: ProcA=[{$outA}], ProcB=[{$outB}]");

        // Exactly one user created
        $this->assertEquals(1, User::where('email', $email)->count());

        // Invitation is consumed
        $invitation->refresh();
        $this->assertTrue($invitation->isAccepted());
    }

    /**
     * Empirical Proof: Two independent operating-system processes competing to deactivate
     * each other.
     * Guaranteed by Owner role mutex and within-transaction actor re-verification:
     * exactly 1 wins, exactly 1 is rejected; baseline owner@asatechub.local remains completely untouched.
     */
    public function test_parallel_os_processes_competing_owner_deactivations(): void
    {
        // 1. Prepare two synthetic active owners in testing database; NEVER touch baseline owner@asatechub.local
        $ownerA = User::firstOrCreate(
            ['email' => 'race.owner.alpha@asatechub.test'],
            [
                'name' => 'Owner Alpha',
                'role_id' => $this->ownerRole->id,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );
        $ownerA->update(['is_active' => true]);

        $ownerB = User::firstOrCreate(
            ['email' => 'race.owner.beta@asatechub.test'],
            [
                'name' => 'Owner Beta',
                'role_id' => $this->ownerRole->id,
                'password' => bcrypt('password'),
                'is_active' => true,
            ]
        );
        $ownerB->update(['is_active' => true]);

        // Baseline owner remains active
        $baselineOwner = User::where('email', 'owner@asatechub.local')->first();
        $this->assertNotNull($baselineOwner);
        $this->assertTrue($baselineOwner->is_active);

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));

        // Process 1: Owner Alpha tries to deactivate Owner Beta
        $scriptContentA = <<<PHP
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
    \$svc = app(App\Services\StaffAdministrationService::class);
    \$actor = App\Models\User::find({$ownerA->id});
    \$target = App\Models\User::find({$ownerB->id});
    \$svc->deactivateStaff(\$actor, \$target);
    echo "STATUS:SUCCESS:DEACTIVATED:" . \$target->id;
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:INVARIANT:" . \$t->getMessage();
}
PHP;

        // Process 2: Owner Beta tries to deactivate Owner Alpha
        $scriptContentB = <<<PHP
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
    \$svc = app(App\Services\StaffAdministrationService::class);
    \$actor = App\Models\User::find({$ownerB->id});
    \$target = App\Models\User::find({$ownerA->id});
    \$svc->deactivateStaff(\$actor, \$target);
    echo "STATUS:SUCCESS:DEACTIVATED:" . \$target->id;
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:INVARIANT:" . \$t->getMessage();
}
PHP;

        $tempWorkerA = tempnam(sys_get_temp_dir(), 'race_own_a_') . '.php';
        $tempWorkerB = tempnam(sys_get_temp_dir(), 'race_own_b_') . '.php';
        file_put_contents($tempWorkerA, $scriptContentA);
        file_put_contents($tempWorkerB, $scriptContentB);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $procA = proc_open('php ' . escapeshellarg($tempWorkerA), $descriptors, $pipesA, base_path());
        $procB = proc_open('php ' . escapeshellarg($tempWorkerB), $descriptors, $pipesB, base_path());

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

        if (file_exists($tempWorkerA)) {
            @unlink($tempWorkerA);
        }
        if (file_exists($tempWorkerB)) {
            @unlink($tempWorkerB);
        }

        $results = [$outA, $outB];
        $successes = array_filter($results, fn ($r) => str_contains($r, 'STATUS:SUCCESS'));
        $rejections = array_filter($results, fn ($r) => str_contains($r, 'STATUS:REJECTED:INVARIANT'));

        // EMPIRICAL PROOF: Exactly 1 deactivation succeeds; exactly 1 is blocked because it was deactivated first
        $this->assertCount(1, $successes, "Expected exactly 1 deactivation to succeed. Outputs: ProcA=[{$outA}] ErrA=[{$errA}], ProcB=[{$outB}] ErrB=[{$errB}]");
        $this->assertCount(1, $rejections, "Expected exactly 1 deactivation to be rejected. Outputs: ProcA=[{$outA}], ProcB=[{$outB}]");

        // CRITICAL INVARIANT: Baseline owner@asatechub.local was never deactivated and remains active
        $baselineOwner->refresh();
        $this->assertTrue($baselineOwner->is_active, "Baseline owner@asatechub.local must never be deactivated.");

        // Exactly one of the two synthetic owners was deactivated
        $ownerA->refresh();
        $ownerB->refresh();
        $this->assertTrue($ownerA->is_active xor $ownerB->is_active, "Exactly one synthetic owner must remain active.");
    }
}

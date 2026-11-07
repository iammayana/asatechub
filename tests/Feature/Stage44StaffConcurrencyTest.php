<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Role;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Stage 4.4 Staff Concurrency Verification Suite
 *
 * Executes isolated multi-process concurrency races using proc_open against
 * independent MariaDB connections on the asatechub_testing database to prove:
 * 1. Concurrent deactivations cannot deactivate the sole active Owner.
 * 2. Concurrent demotions cannot demote the sole active Owner.
 * 3. Concurrent acceptance of the same invitation token creates exactly one user.
 */
class Stage44StaffConcurrencyTest extends TestCase
{
    protected Role $ownerRole;
    protected Role $salesRole;
    protected Role $techRole;

    protected function setUp(): void
    {
        parent::setUp();

        $dbName = DB::connection()->getDatabaseName();
        $this->assertEquals('asatechub_testing', $dbName, 'Concurrency tests must run strictly against asatechub_testing.');

        $this->ownerRole = Role::firstOrCreate(['name' => Role::OWNER], ['display_name' => 'Owner', 'description' => 'Business Owner']);
        $this->salesRole = Role::firstOrCreate(['name' => Role::SALES], ['display_name' => 'Sales', 'description' => 'Sales Staff']);
        $this->techRole = Role::firstOrCreate(['name' => Role::TECHNICIAN], ['display_name' => 'Technician', 'description' => 'Technician']);

        $this->cleanupSyntheticRecords();
    }

    protected function tearDown(): void
    {
        $this->cleanupSyntheticRecords();
        parent::tearDown();
    }

    protected function cleanupSyntheticRecords(): void
    {
        StaffInvitation::where('email_normalized', 'like', 'concurrency.%@asatechub.test')->delete();
        User::where('email', 'like', 'concurrency.%@asatechub.test')->delete();
        User::where('email', 'owner@asatechub.local')->update(['is_active' => true]);
        User::where('email', 'sales@asatechub.local')->update(['is_active' => true]);
        User::where('email', 'technician@asatechub.local')->update(['is_active' => true]);
    }

    /**
     * Test Case 1: Two Owners exist. Both concurrently attempt to deactivate each other.
     * With MariaDB row locking on the Owner role record, exactly one must succeed and
     * the other must be rejected with the sole Owner safeguard.
     */
    public function test_concurrent_owner_deactivation_race_preserves_sole_owner_invariant(): void
    {
        // Deactivate any pre-existing owners so exactly 2 active owners exist
        User::where('role_id', $this->ownerRole->id)->update(['is_active' => false]);

        $ownerA = User::create([
            'name' => 'Concurrency Owner Alpha',
            'email' => 'concurrency.owner.a@asatechub.test',
            'password' => bcrypt('password123'),
            'role_id' => $this->ownerRole->id,
            'is_active' => true,
        ]);

        $ownerB = User::create([
            'name' => 'Concurrency Owner Beta',
            'email' => 'concurrency.owner.b@asatechub.test',
            'password' => bcrypt('password123'),
            'role_id' => $this->ownerRole->id,
            'is_active' => true,
        ]);

        $this->assertEquals(2, User::where('role_id', $this->ownerRole->id)->where('is_active', true)->count());

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
        $ownerAId = $ownerA->id;
        $ownerBId = $ownerB->id;

        // Worker script A: Owner A deactivates Owner B
        $scriptA = <<<PHP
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
    \$actor = App\Models\User::findOrFail({$ownerAId});
    \$target = App\Models\User::findOrFail({$ownerBId});
    \$svc = app(App\Services\StaffAdministrationService::class);
    \$res = \$svc->deactivateStaff(\$actor, \$target);
    echo "STATUS:SUCCESS:DEACTIVATED:" . \$res->id;
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        // Worker script B: Owner B deactivates Owner A
        $scriptB = <<<PHP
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
    \$actor = App\Models\User::findOrFail({$ownerBId});
    \$target = App\Models\User::findOrFail({$ownerAId});
    \$svc = app(App\Services\StaffAdministrationService::class);
    \$res = \$svc->deactivateStaff(\$actor, \$target);
    echo "STATUS:SUCCESS:DEACTIVATED:" . \$res->id;
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        $tempWorkerA = tempnam(sys_get_temp_dir(), 'race_deact_a_') . '.php';
        $tempWorkerB = tempnam(sys_get_temp_dir(), 'race_deact_b_') . '.php';
        file_put_contents($tempWorkerA, $scriptA);
        file_put_contents($tempWorkerB, $scriptB);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $cmdA = 'php ' . escapeshellarg($tempWorkerA);
        $cmdB = 'php ' . escapeshellarg($tempWorkerB);

        $procA = proc_open($cmdA, $descriptors, $pipesA, base_path());
        $procB = proc_open($cmdB, $descriptors, $pipesB, base_path());

        $this->assertIsResource($procA);
        $this->assertIsResource($procB);

        $outA = stream_get_contents($pipesA[1]);
        fclose($pipesA[0]); fclose($pipesA[1]); fclose($pipesA[2]);
        proc_close($procA);

        $outB = stream_get_contents($pipesB[1]);
        fclose($pipesB[0]); fclose($pipesB[1]); fclose($pipesB[2]);
        proc_close($procB);

        @unlink($tempWorkerA);
        @unlink($tempWorkerB);

        $outputs = [$outA, $outB];
        $successCount = 0;
        $rejectedCount = 0;

        foreach ($outputs as $out) {
            if (str_contains($out, 'STATUS:SUCCESS:DEACTIVATED:')) {
                $successCount++;
            }
            if (str_contains($out, 'STATUS:REJECTED:ERROR:') &&
                (str_contains($out, 'Cannot deactivate the last active Owner') || str_contains($out, 'Actor is no longer an active Business Owner'))) {
                $rejectedCount++;
            }
        }

        // Assert exactly one succeeded and exactly one rejected
        $this->assertEquals(1, $successCount, "Exactly one concurrent deactivation must succeed. Outputs: A=[{$outA}] B=[{$outB}]");
        $this->assertEquals(1, $rejectedCount, "Exactly one concurrent deactivation must be rejected. Outputs: A=[{$outA}] B=[{$outB}]");

        // Database invariant: exactly one active Owner remains
        $remainingActiveOwners = User::where('role_id', $this->ownerRole->id)->where('is_active', true)->count();
        $this->assertEquals(1, $remainingActiveOwners, "Exactly 1 active Owner must remain after concurrency race.");
    }

    /**
     * Test Case 2: Two Owners exist. Both concurrently attempt to demote each other to Sales.
     * With MariaDB row locking on the Owner role record, exactly one must succeed and
     * the other must fail with the sole Owner demotion safeguard.
     */
    public function test_concurrent_owner_demotion_race_preserves_sole_owner_invariant(): void
    {
        User::where('role_id', $this->ownerRole->id)->update(['is_active' => false]);

        $ownerA = User::create([
            'name' => 'Concurrency Demote Alpha',
            'email' => 'concurrency.demote.a@asatechub.test',
            'password' => bcrypt('password123'),
            'role_id' => $this->ownerRole->id,
            'is_active' => true,
        ]);

        $ownerB = User::create([
            'name' => 'Concurrency Demote Beta',
            'email' => 'concurrency.demote.b@asatechub.test',
            'password' => bcrypt('password123'),
            'role_id' => $this->ownerRole->id,
            'is_active' => true,
        ]);

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
        $ownerAId = $ownerA->id;
        $ownerBId = $ownerB->id;
        $salesRoleId = $this->salesRole->id;

        $scriptA = <<<PHP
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
    \$actor = App\Models\User::findOrFail({$ownerAId});
    \$target = App\Models\User::findOrFail({$ownerBId});
    \$svc = app(App\Services\StaffAdministrationService::class);
    \$res = \$svc->reassignRole(\$actor, \$target, {$salesRoleId});
    echo "STATUS:SUCCESS:DEMOTED:" . \$res->id;
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        $scriptB = <<<PHP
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
    \$actor = App\Models\User::findOrFail({$ownerBId});
    \$target = App\Models\User::findOrFail({$ownerAId});
    \$svc = app(App\Services\StaffAdministrationService::class);
    \$res = \$svc->reassignRole(\$actor, \$target, {$salesRoleId});
    echo "STATUS:SUCCESS:DEMOTED:" . \$res->id;
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        $tempWorkerA = tempnam(sys_get_temp_dir(), 'race_demote_a_') . '.php';
        $tempWorkerB = tempnam(sys_get_temp_dir(), 'race_demote_b_') . '.php';
        file_put_contents($tempWorkerA, $scriptA);
        file_put_contents($tempWorkerB, $scriptB);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $cmdA = 'php ' . escapeshellarg($tempWorkerA);
        $cmdB = 'php ' . escapeshellarg($tempWorkerB);

        $procA = proc_open($cmdA, $descriptors, $pipesA, base_path());
        $procB = proc_open($cmdB, $descriptors, $pipesB, base_path());

        $outA = stream_get_contents($pipesA[1]);
        fclose($pipesA[0]); fclose($pipesA[1]); fclose($pipesA[2]);
        proc_close($procA);

        $outB = stream_get_contents($pipesB[1]);
        fclose($pipesB[0]); fclose($pipesB[1]); fclose($pipesB[2]);
        proc_close($procB);

        @unlink($tempWorkerA);
        @unlink($tempWorkerB);

        $outputs = [$outA, $outB];
        $successCount = 0;
        $rejectedCount = 0;

        foreach ($outputs as $out) {
            if (str_contains($out, 'STATUS:SUCCESS:DEMOTED:')) {
                $successCount++;
            }
            if (str_contains($out, 'STATUS:REJECTED:ERROR:') &&
                (str_contains($out, 'Cannot demote the last active Owner') || str_contains($out, 'Actor is no longer an active Business Owner'))) {
                $rejectedCount++;
            }
        }

        $this->assertEquals(1, $successCount, "Exactly one concurrent demotion must succeed. Outputs: A=[{$outA}] B=[{$outB}]");
        $this->assertEquals(1, $rejectedCount, "Exactly one concurrent demotion must fail with error. Outputs: A=[{$outA}] B=[{$outB}]");

        $remainingActiveOwners = User::where('role_id', $this->ownerRole->id)->where('is_active', true)->count();
        $this->assertEquals(1, $remainingActiveOwners, "Exactly 1 active Owner must remain after concurrency demotion race.");
    }

    /**
     * Test Case 3: Two separate processes simultaneously attempt to accept the same invitation token.
     * Pessimistic row locking on staff_invitations guarantees atomic single-use: exactly one user
     * is created and the second request is safely rejected.
     */
    public function test_concurrent_invitation_acceptance_race_prevents_duplicate_account_creation(): void
    {
        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);

        $invitingOwner = User::create([
            'name' => 'Concurrency Inviter',
            'email' => 'concurrency.inviter@asatechub.test',
            'password' => bcrypt('password123'),
            'role_id' => $this->ownerRole->id,
            'is_active' => true,
        ]);

        $invitation = StaffInvitation::create([
            'name' => 'Concurrent Accept Staff',
            'email' => 'concurrency.accept.staff@asatechub.test',
            'email_normalized' => 'concurrency.accept.staff@asatechub.test',
            'role_id' => $this->salesRole->id,
            'token_hash' => $tokenHash,
            'invited_by_staff_id' => $invitingOwner->id,
            'expires_at' => now()->addHours(72),
        ]);

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));

        $script = <<<PHP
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
    \$user = \$svc->acceptInvitation('{$rawToken}', [
        'password' => 'SecurePass2026!',
        'password_confirmation' => 'SecurePass2026!',
        'phone' => '08099887766',
    ]);
    echo "STATUS:SUCCESS:ACCEPTED:" . \$user->id;
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        $tempWorker = tempnam(sys_get_temp_dir(), 'race_accept_') . '.php';
        file_put_contents($tempWorker, $script);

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

        @unlink($tempWorker);

        $outputs = [$outA, $outB];
        $successCount = 0;
        $rejectedCount = 0;

        foreach ($outputs as $out) {
            if (str_contains($out, 'STATUS:SUCCESS:ACCEPTED:')) {
                $successCount++;
            }
            if (str_contains($out, 'STATUS:REJECTED:ERROR:')) {
                $rejectedCount++;
            }
        }

        $this->assertEquals(1, $successCount, "Exactly one concurrent acceptance must succeed. Outputs: A=[{$outA}] B=[{$outB}]");
        $this->assertEquals(1, $rejectedCount, "Exactly one concurrent acceptance must fail. Outputs: A=[{$outA}] B=[{$outB}]");

        // Database invariant: exactly one user exists with that email
        $createdUsers = User::where('email', 'concurrency.accept.staff@asatechub.test')->count();
        $this->assertEquals(1, $createdUsers, "Exactly one user must be created in the database.");
    }

    /**
     * Test Case 4: Owner A attempts to concurrently deactivate Owner B and deactivate Self (Owner A)
     * when only two Owners exist. One must succeed, the other must fail, preserving the sole Owner invariant.
     */
    public function test_concurrent_deactivation_of_both_owners_by_same_actor_preserves_sole_owner_invariant(): void
    {
        User::where('role_id', $this->ownerRole->id)->update(['is_active' => false]);

        $ownerA = User::create([
            'name' => 'Concurrency Actor Alpha',
            'email' => 'concurrency.actor.a@asatechub.test',
            'password' => bcrypt('password123'),
            'role_id' => $this->ownerRole->id,
            'is_active' => true,
        ]);

        $ownerB = User::create([
            'name' => 'Concurrency Peer Beta',
            'email' => 'concurrency.peer.b@asatechub.test',
            'password' => bcrypt('password123'),
            'role_id' => $this->ownerRole->id,
            'is_active' => true,
        ]);

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));
        $ownerAId = $ownerA->id;
        $ownerBId = $ownerB->id;

        // Process 1: Owner A deactivates Owner B
        $script1 = <<<PHP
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
    \$actor = App\Models\User::findOrFail({$ownerAId});
    \$target = App\Models\User::findOrFail({$ownerBId});
    \$svc = app(App\Services\StaffAdministrationService::class);
    \$res = \$svc->deactivateStaff(\$actor, \$target);
    echo "STATUS:SUCCESS:DEACTIVATED:" . \$res->id;
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        // Process 2: Owner A deactivates Owner A (Self)
        $script2 = <<<PHP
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
    \$actor = App\Models\User::findOrFail({$ownerAId});
    \$target = App\Models\User::findOrFail({$ownerAId});
    \$svc = app(App\Services\StaffAdministrationService::class);
    \$res = \$svc->deactivateStaff(\$actor, \$target);
    echo "STATUS:SUCCESS:DEACTIVATED:" . \$res->id;
} catch (\Throwable \$t) {
    echo "STATUS:REJECTED:ERROR:" . \$t->getMessage();
}
PHP;

        $tempWorker1 = tempnam(sys_get_temp_dir(), 'race_dual_1_') . '.php';
        $tempWorker2 = tempnam(sys_get_temp_dir(), 'race_dual_2_') . '.php';
        file_put_contents($tempWorker1, $script1);
        file_put_contents($tempWorker2, $script2);

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc1 = proc_open('php ' . escapeshellarg($tempWorker1), $descriptors, $pipes1, base_path());
        $proc2 = proc_open('php ' . escapeshellarg($tempWorker2), $descriptors, $pipes2, base_path());

        $out1 = stream_get_contents($pipes1[1]);
        fclose($pipes1[0]); fclose($pipes1[1]); fclose($pipes1[2]);
        proc_close($proc1);

        $out2 = stream_get_contents($pipes2[1]);
        fclose($pipes2[0]); fclose($pipes2[1]); fclose($pipes2[2]);
        proc_close($proc2);

        @unlink($tempWorker1);
        @unlink($tempWorker2);

        $outputs = [$out1, $out2];
        $successCount = 0;
        $rejectedCount = 0;

        foreach ($outputs as $out) {
            if (str_contains($out, 'STATUS:SUCCESS:DEACTIVATED:')) {
                $successCount++;
            }
            if (str_contains($out, 'STATUS:REJECTED:ERROR:') &&
                (str_contains($out, 'Cannot deactivate the last active Owner') || str_contains($out, 'Actor is no longer an active Business Owner'))) {
                $rejectedCount++;
            }
        }

        $this->assertEquals(1, $successCount, "Exactly one concurrent deactivation must succeed. Outputs: 1=[{$out1}] 2=[{$out2}]");
        $this->assertEquals(1, $rejectedCount, "Exactly one concurrent deactivation must fail with error. Outputs: 1=[{$out1}] 2=[{$out2}]");

        $remainingActiveOwners = User::where('role_id', $this->ownerRole->id)->where('is_active', true)->count();
        $this->assertEquals(1, $remainingActiveOwners, "Exactly 1 active Owner must remain in the database.");
    }
}

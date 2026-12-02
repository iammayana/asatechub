<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Role;
use App\Models\User;
use App\Services\BannerManagementService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BannerPortabilityAndConcurrencyTest extends TestCase
{
    use DatabaseTransactions;

    private function makeOwner(?string $email = null): User
    {
        $role = Role::firstOrCreate(
            ['name' => Role::OWNER],
            ['display_name' => 'Owner', 'description' => 'Owner role']
        );

        return User::create([
            'name' => 'Banner Owner',
            'email' => $email ?? ('banner.owner.'.Str::lower(Str::random(6)).'@asatechub.test'),
            'phone' => '08090000020',
            'password' => Hash::make('Password123!'),
            'role_id' => $role->id,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
    }

    public function test_database_constraint_blocks_two_active_banners_and_allows_many_inactive(): void
    {
        $owner = $this->makeOwner();
        $svc = app(BannerManagementService::class);

        Banner::where('is_active', true)->update(['is_active' => false]);

        $banners = [];
        for ($i = 1; $i <= 5; $i++) {
            $banners[] = $svc->createBanner($owner, ['headline' => "SAMPLE — NOT REAL Draft {$i}"]);
        }

        $this->assertSame(0, Banner::where('is_active', true)->count());

        $svc->activate($owner, $banners[0]);

        $this->expectException(QueryException::class);
        DB::table('banners')->where('id', $banners[1]->id)->update(['is_active' => 1]);
    }

    public function test_atomic_swap_expiry_command_and_schedule_registration(): void
    {
        $owner = $this->makeOwner();
        $svc = app(BannerManagementService::class);
        Banner::where('is_active', true)->update(['is_active' => false]);

        $bannerA = $svc->createBanner($owner, ['headline' => 'SAMPLE — NOT REAL Banner A']);
        $bannerB = $svc->createBanner($owner, ['headline' => 'SAMPLE — NOT REAL Banner B']);
        $expired = $svc->createBanner($owner, [
            'headline' => 'SAMPLE — NOT REAL Expired',
            'expiry_date' => Carbon::yesterday('Africa/Lagos')->toDateString(),
        ]);

        $svc->activate($owner, $bannerA);
        $this->assertTrue($bannerA->fresh()->is_active);

        $svc->activate($owner, $bannerB);
        $this->assertFalse($bannerA->fresh()->is_active);
        $this->assertTrue($bannerB->fresh()->is_active);
        $this->assertSame($bannerB->id, $svc->getActiveHomepageBanner()?->id);

        // Cannot activate an already-expired banner
        try {
            $svc->activate($owner, $expired);
            $this->fail('Expected ValidationException when activating expired banner.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('expiry_date', $e->errors());
        }

        // Direct expired active state gets cleared by command
        $svc->deactivate($owner, $bannerB);
        $expired->forceFill(['is_active' => true])->save();
        $this->assertNull($svc->getActiveHomepageBanner());

        Artisan::call('banners:deactivate-expired');
        $this->assertFalse($expired->fresh()->is_active);

        $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command ?? '');
        $this->assertTrue($events->contains(fn (string $cmd) => str_contains($cmd, 'banners:deactivate-expired')));
    }

    public function test_multi_process_concurrent_banner_activation_serializes_with_single_active_winner(): void
    {
        $dbName = DB::connection()->getDatabaseName();
        $this->assertEquals('asatechub_testing', $dbName, 'Concurrency test must target asatechub_testing.');

        // Ensure clean committed slate outside DatabaseTransactions for child processes
        DB::rollBack();

        $owner = $this->makeOwner('banner.conc.owner@asatechub.test');
        $svc = app(BannerManagementService::class);
        Banner::where('is_active', true)->update(['is_active' => false]);

        $initial = $svc->createBanner($owner, ['headline' => 'SAMPLE — NOT REAL Initial Banner']);
        $svc->activate($owner, $initial);

        $cand1 = $svc->createBanner($owner, ['headline' => 'SAMPLE — NOT REAL Concurrent Banner 1']);
        $cand2 = $svc->createBanner($owner, ['headline' => 'SAMPLE — NOT REAL Concurrent Banner 2']);
        $cand3 = $svc->createBanner($owner, ['headline' => 'SAMPLE — NOT REAL Concurrent Banner 3']);

        $basePath = addslashes(base_path());
        $dbDatabase = addslashes((string) config('database.connections.mysql.database'));

        $makeWorker = static function (int $ownerId, int $bannerId) use ($basePath, $dbDatabase): string {
            return <<<PHP
<?php
putenv('APP_ENV=testing');
putenv('DB_CONNECTION=mysql');
putenv('DB_DATABASE={$dbDatabase}');
\$_ENV['APP_ENV'] = 'testing';
\$_ENV['DB_DATABASE'] = '{$dbDatabase}';
require '{$basePath}/vendor/autoload.php';
\$app = require_once '{$basePath}/bootstrap/app.php';
\$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
config(['database.connections.mysql.database' => '{$dbDatabase}']);
Illuminate\Support\Facades\DB::purge('mysql');
Illuminate\Support\Facades\DB::reconnect('mysql');
try {
    \$owner = App\Models\User::findOrFail({$ownerId});
    \$banner = App\Models\Banner::findOrFail({$bannerId});
    \$res = app(App\Services\BannerManagementService::class)->activate(\$owner, \$banner);
    echo 'OK:' . \$res->id;
} catch (\Throwable \$e) {
    echo 'ERR:' . \$e->getMessage();
}
PHP;
        };

        $tmpFiles = [];
        $procs = [];
        try {
            foreach ([$cand1->id, $cand2->id, $cand3->id] as $bid) {
                $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'banner_conc_'.$bid.'_'.uniqid().'.php';
                file_put_contents($path, $makeWorker($owner->id, $bid));
                $tmpFiles[] = $path;
                $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
                $procs[] = ['proc' => proc_open(PHP_BINARY.' '.escapeshellarg($path), $spec, $pipes), 'pipes' => $pipes];
            }

            $outputs = [];
            foreach ($procs as $entry) {
                fclose($entry['pipes'][0]);
                $outputs[] = stream_get_contents($entry['pipes'][1]);
                fclose($entry['pipes'][1]);
                fclose($entry['pipes'][2]);
                proc_close($entry['proc']);
            }

            foreach ($outputs as $out) {
                $this->assertStringStartsWith('OK:', trim($out), "Concurrent activation returned unexpected output: {$out}");
            }

            $this->assertSame(1, Banner::where('is_active', true)->count());
        } finally {
            foreach ($tmpFiles as $f) {
                if (file_exists($f)) {
                    @unlink($f);
                }
            }
            $ids = [$initial->id, $cand1->id, $cand2->id, $cand3->id];
            DB::table('audit_logs')->where('auditable_type', Banner::class)->whereIn('auditable_id', array_map('strval', $ids))->delete();
            DB::table('banners')->whereIn('id', $ids)->delete();
            DB::table('audit_logs')->where('user_id', $owner->id)->delete();
            DB::table('users')->where('id', $owner->id)->delete();
            DB::beginTransaction();
        }
    }
}

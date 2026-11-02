<?php

namespace Tests\Feature;

use App\Models\DecisionSignOff;
use App\Models\LaunchSetting;
use App\Models\User;
use App\Services\LaunchReadinessService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class LaunchReadinessGateTest extends TestCase
{
    use DatabaseTransactions;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::where('email', 'owner@asatechub.local')->firstOrFail();
    }

    public function test_baseline_launch_gate_is_blocked_due_to_missing_setup_and_unsigned_decisions(): void
    {
        $evaluation = LaunchReadinessService::checkReadiness();

        $this->assertFalse($evaluation['is_ready'], 'Launch gate must be blocked while mandatory fields remain missing.');
        $this->assertEquals('BLOCKED_MISSING_REQUIREMENTS', $evaluation['gate_status']);
        $this->assertGreaterThan(0, $evaluation['summary']['missing_settings']);
        $this->assertGreaterThan(0, $evaluation['summary']['unsigned_decisions']);
        $this->assertFalse(LaunchReadinessService::isReady());
    }

    public function test_launch_gate_opens_only_when_all_mandatory_settings_and_decisions_are_signed_off(): void
    {
        // 1. Configure all mandatory launch settings
        LaunchSetting::where('is_required_for_launch', true)->update([
            'status' => LaunchSetting::STATUS_CONFIGURED,
            'value' => 'Sample Valid Invariant Config',
            'updated_by' => $this->owner->id,
        ]);

        // Verify still not ready because decisions are unsigned
        $this->assertFalse(LaunchReadinessService::isReady());

        // 2. Sign off all 8 operational decisions
        $decisions = DecisionSignOff::all();
        foreach ($decisions as $decision) {
            $options = $decision->options;
            $decision->signOff($options[0], $this->owner, 'Signed off in automated testing');
        }

        // 3. Now gate must evaluate to ready
        $evaluation = LaunchReadinessService::checkReadiness();
        $this->assertTrue($evaluation['is_ready'], 'Launch gate must be open when all settings and decisions are completed.');
        $this->assertEquals('READY_FOR_LAUNCH_REVIEW', $evaluation['gate_status']);
        $this->assertEquals(0, $evaluation['summary']['missing_settings']);
        $this->assertEquals(0, $evaluation['summary']['unsigned_decisions']);
        $this->assertEquals(100, $evaluation['percentage_complete']);
    }

    public function test_a_single_missing_mandatory_setting_blocks_the_go_live_gate(): void
    {
        // Configure all settings
        LaunchSetting::where('is_required_for_launch', true)->update([
            'status' => LaunchSetting::STATUS_CONFIGURED,
            'value' => 'Configured Value',
            'updated_by' => $this->owner->id,
        ]);

        // Sign off all decisions
        foreach (DecisionSignOff::all() as $decision) {
            $decision->signOff($decision->options[0], $this->owner);
        }

        // Set one mandatory setting to missing
        $setting = LaunchSetting::where('key', 'bank.name')->firstOrFail();
        $setting->update([
            'status' => LaunchSetting::STATUS_MISSING,
            'value' => null,
        ]);

        $this->assertFalse(LaunchReadinessService::isReady(), 'Single missing setting must fail the launch gate.');
    }
}

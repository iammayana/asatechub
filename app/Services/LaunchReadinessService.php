<?php

namespace App\Services;

use App\Models\DecisionSignOff;
use App\Models\LaunchSetting;

class LaunchReadinessService
{
    /**
     * Static convenience proxy to evaluate readiness.
     */
    public static function checkReadiness(): array
    {
        return (new self())->evaluate();
    }

    /**
     * Static convenience proxy to check boolean readiness.
     */
    public static function isReady(): bool
    {
        return (new self())->evaluate()['is_ready'];
    }

    /**
     * Evaluate the launch readiness gate.
     * Go-live gate fails (is_ready = false) while ANY launch blocker is Missing.
     */
    public function evaluate(): array
    {
        $settings = LaunchSetting::where('is_required_for_launch', true)->get();
        $decisions = DecisionSignOff::all();

        $missingSettings = [];
        $configuredSettings = [];

        foreach ($settings as $setting) {
            if ($setting->isMissing()) {
                $missingSettings[] = [
                    'key' => $setting->key,
                    'group' => $setting->group,
                    'label' => $setting->label,
                    'help' => $setting->help_text,
                ];
            } else {
                $configuredSettings[] = [
                    'key' => $setting->key,
                    'group' => $setting->group,
                    'label' => $setting->label,
                ];
            }
        }

        $unsignedDecisions = [];
        $signedDecisions = [];

        foreach ($decisions as $decision) {
            if (!$decision->isSignedOff()) {
                $unsignedDecisions[] = [
                    'key' => $decision->decision_key,
                    'title' => $decision->title,
                    'recommended' => $decision->recommended_option,
                ];
            } else {
                $signedDecisions[] = [
                    'key' => $decision->decision_key,
                    'title' => $decision->title,
                    'selected' => $decision->selected_option,
                ];
            }
        }

        $totalSettings = $settings->count();
        $missingSettingsCount = count($missingSettings);
        $configuredSettingsCount = count($configuredSettings);

        $totalDecisions = $decisions->count();
        $unsignedDecisionsCount = count($unsignedDecisions);
        $signedDecisionsCount = count($signedDecisions);

        $totalItems = $totalSettings + $totalDecisions;
        $completedItems = $configuredSettingsCount + $signedDecisionsCount;
        $missingCount = $missingSettingsCount + $unsignedDecisionsCount;

        $isReady = ($missingCount === 0) && ($totalItems > 0);
        $percentage = $totalItems > 0 ? (int) round(($completedItems / $totalItems) * 100) : 0;

        return [
            'is_ready' => $isReady,
            'gate_status' => $isReady ? 'READY_FOR_LAUNCH_REVIEW' : 'BLOCKED_MISSING_REQUIREMENTS',
            'percentage_complete' => $percentage,
            'completed_count' => $completedItems,
            'total_count' => $totalItems,
            'summary' => [
                'total_mandatory_settings' => $totalSettings,
                'configured_settings' => $configuredSettingsCount,
                'missing_settings' => $missingSettingsCount,
                'total_decisions' => $totalDecisions,
                'signed_off_decisions' => $signedDecisionsCount,
                'unsigned_decisions' => $unsignedDecisionsCount,
                'text' => $isReady
                    ? 'All mandatory launch-setup configurations and operational decisions are complete.'
                    : "Launch readiness gate is locked. {$missingCount} mandatory item(s) remain Missing.",
            ],
            'missing_settings' => $missingSettings,
            'unsigned_decisions' => $unsignedDecisions,
        ];
    }

    public function getMissingItems(): array
    {
        $eval = $this->evaluate();
        return array_merge($eval['missing_settings'], $eval['unsigned_decisions']);
    }
}

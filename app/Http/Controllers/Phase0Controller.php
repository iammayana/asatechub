<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\DecisionSignOff;
use App\Models\LaunchSetting;
use App\Services\LaunchReadinessService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class Phase0Controller extends Controller
{
    /**
     * Display the Phase 0 Foundation Dashboard.
     */
    public function index(Request $request): Response
    {
        $gate = LaunchReadinessService::checkReadiness();

        $categories = Category::orderBy('display_order')->get()->map(function ($cat) {
            return [
                'id' => $cat->id,
                'name' => $cat->name,
                'slug' => $cat->slug,
                'description' => $cat->description,
                'is_active' => (bool) $cat->is_active,
            ];
        });

        $launchSettings = LaunchSetting::orderBy('group')->orderBy('key')->get()->map(function ($setting) {
            return [
                'key' => $setting->key,
                'group' => $setting->group,
                'status' => $setting->status,
                'is_secret' => (bool) $setting->is_secret,
                'display_value' => $setting->getSafeValue(),
                'description' => $setting->description,
            ];
        });

        $decisions = DecisionSignOff::orderBy('decision_key')->get()->map(function ($dec) {
            return [
                'decision_key' => $dec->decision_key,
                'title' => $dec->title,
                'status' => $dec->status,
                'governing_spec' => $dec->governing_spec,
                'chosen_option' => $dec->chosen_option,
            ];
        });

        $recentAudits = AuditLog::with('user.role')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(function ($log) {
                return [
                    'id' => $log->id,
                    'event' => $log->action,
                    'auditable_type' => class_basename($log->auditable_type ?? 'System'),
                    'user_name' => $log->user?->name ?? 'System Seeder',
                    'user_role' => $log->user?->role?->name ?? 'System',
                    'created_at' => $log->created_at->format('Y-m-d H:i:s'),
                ];
            });

        return Inertia::render('Phase0/Foundation', [
            'gate' => $gate,
            'categories' => $categories,
            'launchSettings' => $launchSettings,
            'decisions' => $decisions,
            'recentAudits' => $recentAudits,
        ]);
    }
}

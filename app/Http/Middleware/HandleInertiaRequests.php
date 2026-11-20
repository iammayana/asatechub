<?php

namespace App\Http\Middleware;

use App\Services\LaunchReadinessService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template loaded on first visit.
     */
    protected $rootView = 'app';

    /**
     * Determines asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define default shared props.
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at?->toISOString(),
                    'is_verified' => $user->email_verified_at !== null,
                ] : null,
                'role_slug' => $user?->role?->name,
                'is_owner' => $user ? $user->isOwner() : false,
                'is_sales' => $user ? $user->isSales() : false,
                'is_technician' => $user ? $user->isTechnician() : false,
                'is_staff' => $user ? $user->isStaff() : false,
                'is_customer' => $user ? $user->isCustomer() : false,
            ],
            'brand' => [
                'name' => 'ASATECHUB',
                'tagline' => 'Technology • Reliability • Customer Satisfaction',
                'positioning' => 'Your Partner for Computer Products and ICT Solutions',
                'domain' => 'asatechub.com',
                'location' => 'Kaduna State, Nigeria',
            ],
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
                'info' => fn () => $request->session()->get('info'),
            ],
            'gate' => fn () => $user && $user->isStaff()
                ? app(LaunchReadinessService::class)->evaluate()
                : null,
        ];
    }
}

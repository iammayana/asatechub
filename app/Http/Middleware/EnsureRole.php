<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    /**
     * Handle an incoming request and enforce server-side role boundaries.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @param  string  ...$roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            session()->put('url.intended', $request->fullUrl());

            if ($request->expectsJson()) {
                abort(401, 'Unauthenticated.');
            }

            return redirect()->route('login')->with('info', 'Please sign in to proceed with checkout.');
        }

        // Authoritative next-request database re-verification: do not trust stale session/memory identity
        /** @var \App\Models\User|null $freshUser */
        $freshUser = \App\Models\User::with('role')->find($user->id);

        if (! $freshUser || ! $freshUser->is_active) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403, 'Your staff account has been deactivated. Please contact the Business Owner.');
        }

        // Keep runtime request and auth user synchronized with fresh database state
        $request->setUserResolver(fn () => $freshUser);
        auth()->setUser($freshUser);

        // Check if role is authorized on the freshly retrieved user model
        $userRole = $freshUser->role?->name;

        // If 'customer' is passed, allow only active customer actor (role_id === null)
        if (in_array('customer', $roles, true)) {
            if ($freshUser->isCustomer()) {
                return $next($request);
            }

            abort(403, 'Forbidden. Staff accounts cannot access customer-only operations.');
        }

        // If 'staff' is passed, allow any active staff member (Owner, Sales, Technician)
        if (in_array('staff', $roles, true) && $freshUser->isStaff()) {
            return $next($request);
        }

        if ($userRole && in_array($userRole, $roles, true)) {
            return $next($request);
        }

        // Refuse forbidden access with server-enforced 403
        abort(403, 'Forbidden. Your assigned role cannot access this resource.');
    }
}

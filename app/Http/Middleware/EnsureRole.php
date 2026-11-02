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

        if (!$user) {
            if ($request->expectsJson()) {
                abort(401, 'Unauthenticated.');
            }
            return redirect()->route('login');
        }

        // If inactive, block session
        if (!$user->is_active) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            abort(403, 'Your staff account has been deactivated. Please contact the Business Owner.');
        }

        // Check if role is authorized
        $userRole = $user->role?->name;

        // If 'staff' is passed, allow any staff member (Owner, Sales, Technician)
        if (in_array('staff', $roles, true) && $user->isStaff()) {
            return $next($request);
        }

        if ($userRole && in_array($userRole, $roles, true)) {
            return $next($request);
        }

        // Refuse forbidden access with server-enforced 403
        abort(403, 'Forbidden. Your assigned role cannot access this resource.');
    }
}

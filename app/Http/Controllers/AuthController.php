<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    /**
     * Show the login screen.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    /**
     * Handle incoming authentication request.
     */
    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if ($user && ! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['This account has been deactivated. Please contact the Owner.'],
            ]);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials do not match our records.'],
            ]);
        }

        $request->session()->regenerate();

        /** @var User $authenticatedUser */
        $authenticatedUser = Auth::user();

        AuditLog::record(
            'auth.login',
            $authenticatedUser,
            null,
            ['ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 255)]
        );

        $intendedUrl = $request->session()->pull('url.intended');
        $defaultUrl = $this->determineDefaultLandingUrl($authenticatedUser);
        $redirectUrl = $this->sanitizeIntendedUrl($intendedUrl, $authenticatedUser, $defaultUrl);

        return redirect()->to($redirectUrl)->with('success', 'Signed in successfully.');
    }

    /**
     * Determine the canonical default landing URL based on the user's role.
     */
    protected function determineDefaultLandingUrl(User $user): string
    {
        if ($user->isOwner()) {
            return route('admin.dashboard');
        }

        if ($user->isSales()) {
            return route('admin.sales.dashboard');
        }

        if ($user->isTechnician()) {
            return route('admin.technician.jobs');
        }

        return route('home');
    }

    /**
     * Sanitize untrusted intended redirect targets against the user's role-based allowlist.
     */
    protected function sanitizeIntendedUrl(?string $intendedUrl, User $user, string $defaultUrl): string
    {
        if (empty($intendedUrl)) {
            return $defaultUrl;
        }

        $path = parse_url($intendedUrl, PHP_URL_PATH) ?? '';

        // If path is external, discard
        if (str_starts_with($intendedUrl, 'http://') || str_starts_with($intendedUrl, 'https://')) {
            $intendedHost = parse_url($intendedUrl, PHP_URL_HOST);
            $appHost = parse_url(config('app.url', 'http://localhost'), PHP_URL_HOST);
            if ($intendedHost && $appHost && strtolower($intendedHost) !== strtolower($appHost)) {
                return $defaultUrl;
            }
        }

        // Customer cannot access any /admin path
        if ($user->isCustomer() && str_starts_with($path, '/admin')) {
            return $defaultUrl;
        }

        // Technician cannot access non-technician admin paths
        if ($user->isTechnician()) {
            if (str_starts_with($path, '/admin') && ! str_starts_with($path, '/admin/technician')) {
                return $defaultUrl;
            }
        }

        // Sales cannot access owner-only admin paths
        if ($user->isSales()) {
            $ownerOnlyPaths = [
                '/admin/bank-settings',
                '/admin/foundation',
                '/admin/staff',
                '/admin/reports/cost-margin',
            ];
            foreach ($ownerOnlyPaths as $restricted) {
                if (str_starts_with($path, $restricted)) {
                    return $defaultUrl;
                }
            }
        }

        return $intendedUrl;
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        if (Auth::check()) {
            AuditLog::record(
                'auth.logout',
                Auth::user(),
                null,
                ['ip' => $request->ip()]
            );
        }

        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/')->with('success', 'Logged out successfully.');
    }
}

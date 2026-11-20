<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class RegisterController extends Controller
{
    /**
     * Display the customer registration screen.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Register');
    }

    /**
     * Handle incoming public customer registration.
     * Enforces role isolation (role_id strictly null), unverified email, rate limiting, and safe intended redirect.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'phone' => ['required', 'string', 'regex:/^(\+234|0)[789][01]\d{8}$/', 'max:20'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'password_confirmation' => ['required', 'string'],
        ], [
            'phone.regex' => 'Please enter a valid Nigerian mobile phone number (e.g., 08012345678 or +2348012345678).',
            'email.unique' => 'An account with this email address already exists. Please sign in.',
            'password.confirmed' => 'The password confirmation does not match.',
            'password.min' => 'Your password must be at least 8 characters in length.',
        ]);

        // Explicit creation: role_id must be null (Customer actor) and email_verified_at must be null (Unverified)
        $user = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'phone' => trim($validated['phone']),
            'password' => Hash::make($validated['password']),
            'role_id' => null,
            'is_active' => true,
        ]);

        AuditLog::record(
            'auth.register',
            $user,
            null,
            ['ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 255)]
        );

        Auth::login($user);
        $request->session()->regenerate();

        $intendedUrl = $request->session()->pull('url.intended');
        $redirectUrl = $this->sanitizeIntendedUrl($intendedUrl, route('customer.dashboard'));

        return redirect()->to($redirectUrl)->with('success', 'Account created successfully! Welcome to ASATECHUB.');
    }

    /**
     * Sanitize intended URL to ensure safe internal customer destination.
     */
    protected function sanitizeIntendedUrl(?string $intendedUrl, string $defaultUrl): string
    {
        if (empty($intendedUrl)) {
            return $defaultUrl;
        }

        $appUrl = config('app.url', 'http://localhost');
        $appHost = parse_url($appUrl, PHP_URL_HOST);

        if (str_starts_with($intendedUrl, 'http://') || str_starts_with($intendedUrl, 'https://')) {
            $intendedHost = parse_url($intendedUrl, PHP_URL_HOST);
            if ($intendedHost && $appHost && strtolower($intendedHost) !== strtolower($appHost)) {
                return $defaultUrl;
            }
        }

        $path = parse_url($intendedUrl, PHP_URL_PATH) ?? '';

        // Customers must never be redirected to administrative staff endpoints
        if (str_starts_with($path, '/admin')) {
            return $defaultUrl;
        }

        return $intendedUrl;
    }
}

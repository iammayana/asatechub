<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\Account\CustomerPasswordResetMailable;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController extends Controller
{
    public function showForgotForm(): Response
    {
        return Inertia::render('Auth/ForgotPassword');
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
        ], [
            'email.required' => 'Please enter your account email address.',
            'email.email' => 'Please enter a valid email address.',
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::where('email', $email)->first();

        // Explicit DEC-P2-06 policy: guest customer self-service reset excludes internal staff accounts (Owner/Sales/Technician)
        if ($user && $user->is_active && $user->isCustomer()) {
            $broker = Password::broker();

            if (!$broker->getRepository()->recentlyCreatedToken($user)) {
                $token = $broker->createToken($user);
                $expiresMinutes = (int) config('auth.passwords.users.expire', 60);
                $resetUrl = route('password.reset', [
                    'token' => $token,
                    'email' => $user->email,
                ]);

                AuditLog::record(
                    'auth.password_reset_requested',
                    $user,
                    null,
                    [
                        'ip' => $request->ip(),
                        'expires_minutes' => $expiresMinutes,
                    ],
                    $user->id
                );

                Mail::to($user->email)->send(new CustomerPasswordResetMailable($resetUrl, $expiresMinutes));
            }
        }

        return back()->with(
            'success',
            'If an active account matches that email address, a password reset link has been sent (valid for 60 minutes).'
        );
    }

    public function showResetForm(Request $request, string $token): Response
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.required' => 'Please enter your account email address.',
            'email.email' => 'Please enter a valid email address.',
            'password.required' => 'Please enter a new password.',
            'password.min' => 'Your new password must be at least 8 characters.',
            'password.confirmed' => 'The password confirmation does not match.',
        ]);

        $email = strtolower(trim($validated['email']));
        $targetUser = User::where('email', $email)->first();

        if ($targetUser && !$targetUser->isCustomer()) {
            throw ValidationException::withMessages([
                'email' => ['Staff accounts cannot use customer self-service password reset. Please contact the Owner.'],
            ]);
        }

        if ($targetUser && !$targetUser->is_active) {
            throw ValidationException::withMessages([
                'email' => ['This account has been deactivated and cannot reset its password. Please contact the Owner.'],
            ]);
        }

        $status = Password::broker()->reset(
            [
                'token' => $validated['token'],
                'email' => $email,
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            function (User $user, string $password) use ($request): void {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                AuditLog::record(
                    'auth.password_reset_completed',
                    $user,
                    null,
                    ['ip' => $request->ip()],
                    $user->id
                );
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with(
                'success',
                'Your password has been reset. Please sign in with your new password.'
            );
        }

        throw ValidationException::withMessages([
            'email' => [__($status)],
        ]);
    }
}

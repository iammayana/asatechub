<?php

declare(strict_types=1);

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Customer\UpdateCustomerPasswordRequest;
use App\Http\Requests\Customer\UpdateCustomerProfileRequest;
use App\Services\CustomerAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerAccountController extends Controller
{
    public function __construct(
        protected CustomerAccountService $accountService
    ) {}

    public function updateProfile(UpdateCustomerProfileRequest $request): RedirectResponse
    {
        $result = $this->accountService->updateProfile(
            $request->user(),
            $request->validated(),
            $request->ip()
        );

        $message = $result['email_change_initiated']
            ? "Profile updated. A confirmation link has been sent to {$result['pending_new_email']} — your current email remains active until confirmed."
            : 'Profile details updated successfully.';

        return redirect()->route('customer.profile')->with('success', $message);
    }

    /**
     * Read-only email change confirmation landing page.
     * Strictly validates token state without mutating the user's email on GET.
     */
    public function showEmailChangeConfirmation(Request $request, string $token): Response
    {
        $user = $request->user();
        $result = $this->accountService->validatePendingEmailChange($user, $token);
        $pending = $result['pending_request'];

        return Inertia::render('Customer/ConfirmEmailChange', [
            'token' => $token,
            'valid' => $result['valid'],
            'reason' => $result['reason'],
            'current_email' => $user->email,
            'pending_new_email' => $pending?->new_email,
            'expires_at' => $pending?->expires_at?->format('d M Y, h:i A'),
        ]);
    }

    /**
     * Explicit POST action confirming the pending email change.
     */
    public function confirmEmailChange(Request $request, string $token): RedirectResponse
    {
        $updatedUser = $this->accountService->confirmEmailChange($request->user(), $token);
        $request->session()->regenerate();

        return redirect()->route('customer.profile')->with(
            'success',
            "Your email address has been updated and verified to {$updatedUser->email}."
        );
    }

    public function updatePassword(UpdateCustomerPasswordRequest $request): RedirectResponse
    {
        $this->accountService->updatePassword(
            $request->user(),
            (string) $request->input('current_password'),
            (string) $request->input('password')
        );

        $request->session()->regenerate();

        return redirect()->route('customer.profile')->with(
            'success',
            'Your password has been updated securely.'
        );
    }
}

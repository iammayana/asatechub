<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptStaffInvitationRequest;
use App\Models\StaffInvitation;
use App\Services\StaffAdministrationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class StaffInvitationAcceptanceController extends Controller
{
    /**
     * Show the public invitation onboarding screen.
     * Enforces Referrer-Policy: no-referrer and Cache-Control: no-store to protect bearer tokens.
     */
    public function show(Request $request, string $token): Response
    {
        $renderWithHeaders = function (bool $isValid, ?string $errorMessage = null, ?array $invitation = null) use ($request): Response {
            $props = [
                'isValid' => $isValid,
            ];
            if ($errorMessage !== null) {
                $props['errorMessage'] = $errorMessage;
            }
            if ($invitation !== null) {
                $props['invitation'] = $invitation;
            }

            $response = Inertia::render('Auth/AcceptStaffInvitation', $props)->toResponse($request);
            $response->headers->set('Referrer-Policy', 'no-referrer');
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
            $response->headers->set('Pragma', 'no-cache');

            return $response;
        };

        // Format check: 256-bit hexadecimal string (64 characters)
        if (strlen($token) !== 64 || ! ctype_xdigit($token)) {
            return $renderWithHeaders(
                false,
                'This invitation link is invalid or malformed. Please contact the Business Owner.'
            );
        }

        $tokenHash = hash('sha256', $token);

        /** @var StaffInvitation|null $invitation */
        $invitation = StaffInvitation::where('token_hash', $tokenHash)
            ->with('role')
            ->first();

        if (! $invitation) {
            return $renderWithHeaders(
                false,
                'This invitation link is invalid, consumed, or does not exist. Please contact the Business Owner.'
            );
        }

        if ($invitation->accepted_at !== null) {
            return $renderWithHeaders(
                false,
                'This invitation has already been accepted and cannot be reused. Please sign in.'
            );
        }

        if ($invitation->revoked_at !== null) {
            return $renderWithHeaders(
                false,
                'This invitation has been revoked by the Business Owner. Please request a new invitation.'
            );
        }

        if ($invitation->expires_at && $invitation->expires_at->isPast()) {
            return $renderWithHeaders(
                false,
                'This invitation has expired (72-hour validity window). Please request a new invitation from the Business Owner.'
            );
        }

        // Active pending invitation: render safe props with zero token leakage
        return $renderWithHeaders(
            true,
            null,
            [
                'name' => $invitation->name,
                'email' => $invitation->email,
                'role_name' => $invitation->role?->name,
                'role_display' => $invitation->role?->display_name ?? ucfirst($invitation->role?->name ?? 'Staff'),
                'expires_at' => $invitation->expires_at?->toIso8601String(),
            ]
        );
    }

    /**
     * Accept the staff invitation, establish password, and create account atomically.
     */
    public function accept(
        AcceptStaffInvitationRequest $request,
        string $token,
        StaffAdministrationService $service
    ): RedirectResponse {
        try {
            $service->acceptInvitation($token, $request->validated());

            return redirect()
                ->route('login')
                ->with('success', 'Staff account activated successfully! You may now sign in with your credentials.')
                ->withHeaders([
                    'Referrer-Policy' => 'no-referrer',
                ]);
        } catch (Throwable $e) {
            return back()
                ->withErrors(['token' => $e->getMessage()])
                ->withHeaders([
                    'Referrer-Policy' => 'no-referrer',
                ]);
        }
    }
}

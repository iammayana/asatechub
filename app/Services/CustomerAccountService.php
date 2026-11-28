<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\Account\CustomerEmailChangeConfirmMailable;
use App\Models\AuditLog;
use App\Models\EmailChangeRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CustomerAccountService
{
    /**
     * Update authenticated customer's approved profile fields and initiate pending email change if email changed.
     * Existing email remains active until the pending change token is explicitly confirmed via POST.
     *
     * @return array{user: User, email_change_initiated: bool, pending_new_email: ?string}
     */
    public function updateProfile(User $user, array $data, ?string $ip = null): array
    {
        if (!$user->isCustomer() || !$user->is_active) {
            throw new AuthorizationException('Only active customer accounts may update customer profile details here.');
        }

        $requestedEmail = strtolower(trim((string) $data['email']));
        $currentEmail = strtolower(trim((string) $user->email));
        $emailChanged = $requestedEmail !== $currentEmail;

        if ($emailChanged && User::where('email', $requestedEmail)->where('id', '!=', $user->id)->exists()) {
            throw ValidationException::withMessages([
                'email' => ['An account with this email address already exists. Please use a different email address.'],
            ]);
        }

        $rawToken = null;
        $pendingRequest = null;

        DB::transaction(function () use ($user, $data, $requestedEmail, $emailChanged, $ip, &$rawToken, &$pendingRequest) {
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->firstOrFail();

            $oldProfile = [
                'name' => $lockedUser->name,
                'phone' => $lockedUser->phone,
                'whatsapp_phone' => $lockedUser->whatsapp_phone,
            ];

            $lockedUser->name = trim((string) $data['name']);
            $lockedUser->phone = trim((string) $data['phone']);
            $lockedUser->whatsapp_phone = isset($data['whatsapp_phone']) && trim((string) $data['whatsapp_phone']) !== ''
                ? trim((string) $data['whatsapp_phone'])
                : null;
            $lockedUser->save();

            AuditLog::record(
                'customer.profile_updated',
                $lockedUser,
                $oldProfile,
                [
                    'name' => $lockedUser->name,
                    'phone' => $lockedUser->phone,
                    'whatsapp_phone' => $lockedUser->whatsapp_phone,
                ],
                $lockedUser->id
            );

            if ($emailChanged) {
                if (User::where('email', $requestedEmail)->where('id', '!=', $lockedUser->id)->exists()) {
                    throw ValidationException::withMessages([
                        'email' => ['An account with this email address already exists. Please use a different email address.'],
                    ]);
                }

                // Invalidate any superseded pending requests for this user
                EmailChangeRequest::where('user_id', $lockedUser->id)
                    ->whereNull('consumed_at')
                    ->whereNull('invalidated_at')
                    ->update(['invalidated_at' => now()]);

                $rawToken = bin2hex(random_bytes(32));
                $tokenHash = hash('sha256', $rawToken);

                $pendingRequest = EmailChangeRequest::create([
                    'user_id' => $lockedUser->id,
                    'current_email' => $lockedUser->email,
                    'new_email' => $requestedEmail,
                    'token_hash' => $tokenHash,
                    'expires_at' => now()->addMinutes(EmailChangeRequest::TOKEN_EXPIRY_MINUTES),
                    'requested_ip' => $ip,
                ]);

                AuditLog::record(
                    'customer.email_change_requested',
                    $lockedUser,
                    ['current_email' => $lockedUser->email],
                    ['pending_new_email' => $requestedEmail, 'expires_at' => $pendingRequest->expires_at->toIso8601String()],
                    $lockedUser->id
                );
            }
        });

        if ($emailChanged && $pendingRequest !== null && $rawToken !== null) {
            $freshUser = $user->fresh();
            $confirmUrl = route('customer.email-change.show', ['token' => $rawToken]);
            Mail::to($pendingRequest->new_email)->send(
                new CustomerEmailChangeConfirmMailable(
                    customerName: $freshUser->name,
                    newEmail: $pendingRequest->new_email,
                    confirmUrl: $confirmUrl,
                    expiresMinutes: EmailChangeRequest::TOKEN_EXPIRY_MINUTES
                )
            );
        }

        return [
            'user' => $user->fresh(),
            'email_change_initiated' => $emailChanged,
            'pending_new_email' => $pendingRequest?->new_email,
        ];
    }

    /**
     * Read-only validation of a pending email change token for GET landing view.
     * Strictly never mutates user email or token state.
     *
     * @return array{valid: bool, reason: ?string, pending_request: ?EmailChangeRequest}
     */
    public function validatePendingEmailChange(User $user, string $rawToken): array
    {
        if (!$user->isCustomer() || !$user->is_active) {
            throw new AuthorizationException('Only active customer accounts may confirm customer email changes.');
        }

        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            return [
                'valid' => false,
                'reason' => 'This email confirmation link is invalid or malformed.',
                'pending_request' => null,
            ];
        }

        $tokenHash = hash('sha256', $rawToken);
        $record = EmailChangeRequest::where('token_hash', $tokenHash)->first();

        if (!$record) {
            return [
                'valid' => false,
                'reason' => 'This email confirmation link could not be found.',
                'pending_request' => null,
            ];
        }

        if ($record->user_id !== $user->id) {
            throw new AuthorizationException('Forbidden. This email confirmation link belongs to a different account.');
        }

        if ($record->consumed_at !== null) {
            return [
                'valid' => false,
                'reason' => 'This email confirmation link has already been used.',
                'pending_request' => $record,
            ];
        }

        if ($record->invalidated_at !== null) {
            return [
                'valid' => false,
                'reason' => 'This email confirmation link was superseded by a newer request.',
                'pending_request' => $record,
            ];
        }

        if ($record->expires_at === null || $record->expires_at->isPast()) {
            return [
                'valid' => false,
                'reason' => 'This email confirmation link has expired. Please request the change again from your profile.',
                'pending_request' => $record,
            ];
        }

        if (User::where('email', $record->new_email)->where('id', '!=', $user->id)->exists()) {
            return [
                'valid' => false,
                'reason' => 'The requested email address is now registered to another account.',
                'pending_request' => $record,
            ];
        }

        return [
            'valid' => true,
            'reason' => null,
            'pending_request' => $record,
        ];
    }

    /**
     * Explicit POST execution that commits the pending email change, marks token consumed, and audits safely.
     */
    public function confirmEmailChange(User $user, string $rawToken): User
    {
        if (!$user->isCustomer() || !$user->is_active) {
            throw new AuthorizationException('Only active customer accounts may confirm customer email changes.');
        }

        if (!preg_match('/^[a-f0-9]{64}$/', $rawToken)) {
            throw ValidationException::withMessages([
                'token' => ['This email confirmation link is invalid or malformed.'],
            ]);
        }

        $tokenHash = hash('sha256', $rawToken);

        return DB::transaction(function () use ($user, $tokenHash) {
            $record = EmailChangeRequest::where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                throw ValidationException::withMessages([
                    'token' => ['This email confirmation link could not be found.'],
                ]);
            }

            if ($record->user_id !== $user->id) {
                throw new AuthorizationException('Forbidden. This email confirmation link belongs to a different account.');
            }

            if (!$record->isPending()) {
                throw ValidationException::withMessages([
                    'token' => ['This email confirmation link is no longer active (used, superseded, or expired).'],
                ]);
            }

            if (User::where('email', $record->new_email)->where('id', '!=', $user->id)->exists()) {
                throw ValidationException::withMessages([
                    'token' => ['The requested email address is already registered to another account.'],
                ]);
            }

            $lockedUser = User::where('id', $user->id)->lockForUpdate()->firstOrFail();
            $oldEmail = $lockedUser->email;

            $lockedUser->email = $record->new_email;
            $lockedUser->email_verified_at = now();
            $lockedUser->save();

            $record->consumed_at = now();
            $record->save();

            // Cleanly invalidate any remaining pending requests for safety
            EmailChangeRequest::where('user_id', $lockedUser->id)
                ->where('id', '!=', $record->id)
                ->whereNull('consumed_at')
                ->whereNull('invalidated_at')
                ->update(['invalidated_at' => now()]);

            AuditLog::record(
                'customer.email_change_confirmed',
                $lockedUser,
                ['email' => $oldEmail],
                ['email' => $lockedUser->email],
                $lockedUser->id
            );

            return $lockedUser;
        });
    }

    /**
     * Update authenticated customer's password after verifying current password.
     * Never logs raw passwords.
     */
    public function updatePassword(User $user, string $currentPassword, string $newPassword): User
    {
        if (!$user->isCustomer() || !$user->is_active) {
            throw new AuthorizationException('Only active customer accounts may update customer passwords here.');
        }

        if (!Hash::check($currentPassword, $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Your current password does not match our records.'],
            ]);
        }

        return DB::transaction(function () use ($user, $newPassword) {
            $lockedUser = User::where('id', $user->id)->lockForUpdate()->firstOrFail();
            $lockedUser->password = Hash::make($newPassword);
            $lockedUser->setRememberToken(Str::random(60));
            $lockedUser->save();

            AuditLog::record(
                'customer.password_updated',
                $lockedUser,
                null,
                ['updated_at' => now()->toIso8601String()],
                $lockedUser->id
            );

            return $lockedUser;
        });
    }
}

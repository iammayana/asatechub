<?php

declare(strict_types=1);

namespace App\Services;

use App\Mail\StaffInvitationMail;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class StaffAdministrationService
{
    /**
     * Issue a single-use staff invitation with 72-hour validity (DEC-P2-05 & DEC-P2-06).
     *
     * @param  User  $invitingOwner
     * @param  array{name: string, email: string, role_id: int}  $data
     * @return array{invitation: StaffInvitation, token: string}
     */
    public function inviteStaff(User $invitingOwner, array $data): array
    {
        $this->assertActiveOwner($invitingOwner);
        $this->assertMailTransportPermitted();

        $role = Role::findOrFail($data['role_id']);
        if (! in_array($role->name, Role::STAFF_ROLES, true)) {
            throw ValidationException::withMessages([
                'role_id' => ['The specified role is not an authorized staff role.'],
            ]);
        }

        $emailNormalized = strtolower(trim($data['email']));
        $name = trim($data['name']);

        if (empty($name)) {
            throw ValidationException::withMessages([
                'name' => ['The staff member name is required.'],
            ]);
        }

        // DEC-P2-06: Strict identity separation between customers and staff
        $existingUser = User::where('email', $emailNormalized)->first();
        if ($existingUser) {
            if ($existingUser->isCustomer()) {
                throw ValidationException::withMessages([
                    'email' => ['This email belongs to an existing customer account. ASATECHUB requires strict identity separation between customer and staff accounts.'],
                ]);
            }

            throw ValidationException::withMessages([
                'email' => ['A staff account already exists with this email address.'],
            ]);
        }

        return DB::transaction(function () use ($invitingOwner, $role, $emailNormalized, $data, $name) {
            // P0: Lock and inspect all pending unaccepted, unrevoked invitations for this email
            $pendingInvitations = StaffInvitation::where('email_normalized', $emailNormalized)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->lockForUpdate()
                ->get();

            foreach ($pendingInvitations as $pending) {
                if ($pending->expires_at->isFuture()) {
                    throw ValidationException::withMessages([
                        'email' => ['An active staff invitation has already been issued for this email address. Revoke or resend the existing invitation instead.'],
                    ]);
                }

                // If existing invitation has expired past 72h, mark terminal (revoked) to free the unique slot
                $pending->update([
                    'revoked_at' => now(),
                    'revoked_by_staff_id' => $invitingOwner->id,
                ]);

                AuditLog::record(
                    'staff.invitation_revoked',
                    $pending,
                    null,
                    [
                        'invitation_id' => $pending->id,
                        'email' => $pending->email,
                        'reason' => 'automatic_expiry_closure_on_reissue',
                    ],
                    $invitingOwner->id
                );
            }

            // Cryptographically secure 256-bit token (64 hex characters)
            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $expiresAt = now()->addHours(72);

            $invitation = StaffInvitation::create([
                'name' => $name,
                'email' => trim($data['email']),
                'email_normalized' => $emailNormalized,
                'role_id' => $role->id,
                'token_hash' => $tokenHash,
                'invited_by_staff_id' => $invitingOwner->id,
                'expires_at' => $expiresAt,
            ]);

            // Append-only audit record: zero raw tokens or hashes logged
            AuditLog::record(
                'staff.invitation_created',
                $invitation,
                null,
                [
                    'invitation_id' => $invitation->id,
                    'email' => $invitation->email,
                    'role' => $role->name,
                    'expires_at' => $expiresAt->toIso8601String(),
                ],
                $invitingOwner->id
            );

            // P1 Commit-Safe Delivery: Dispatch mail strictly after the transaction commits successfully
            DB::afterCommit(function () use ($invitation, $rawToken) {
                Mail::to($invitation->email)->send(new StaffInvitationMail($invitation, $rawToken));
            });

            return [
                'invitation' => $invitation,
                'token' => $rawToken,
            ];
        }, 3);
    }

    /**
     * Accept a staff invitation and establish the staff user account atomically.
     *
     * @param  string  $rawToken
     * @param  array{password: string, password_confirmation: string, phone?: string|null}  $userData
     */
    public function acceptInvitation(string $rawToken, array $userData): User
    {
        if (strlen($rawToken) !== 64 || ! ctype_xdigit($rawToken)) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or malformed invitation link.'],
            ]);
        }

        if (empty($userData['password']) || strlen($userData['password']) < 8) {
            throw ValidationException::withMessages([
                'password' => ['Password must be at least 8 characters in length.'],
            ]);
        }

        if (($userData['password'] ?? null) !== ($userData['password_confirmation'] ?? null)) {
            throw ValidationException::withMessages([
                'password' => ['Password confirmation does not match.'],
            ]);
        }

        $tokenHash = hash('sha256', $rawToken);

        return DB::transaction(function () use ($rawToken, $tokenHash, $userData) {
            /** @var StaffInvitation|null $invitation */
            $invitation = StaffInvitation::where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (! $invitation) {
                throw ValidationException::withMessages([
                    'token' => ['Invalid or consumed invitation link.'],
                ]);
            }

            if ($invitation->accepted_at !== null) {
                throw ValidationException::withMessages([
                    'token' => ['This invitation has already been used.'],
                ]);
            }

            if ($invitation->revoked_at !== null) {
                throw ValidationException::withMessages([
                    'token' => ['This invitation has been revoked. Please contact the Business Owner.'],
                ]);
            }

            if ($invitation->expires_at->isPast()) {
                throw ValidationException::withMessages([
                    'token' => ['This invitation has expired (72-hour validity window). Please request a new invitation.'],
                ]);
            }

            // DEC-P2-06: Strict rejection if user account exists
            $existingUser = User::where('email', $invitation->email_normalized)
                ->lockForUpdate()
                ->first();

            if ($existingUser) {
                throw ValidationException::withMessages([
                    'email' => ['An account with this email address already exists. Automatic customer-to-staff promotion is strictly forbidden.'],
                ]);
            }

            $role = Role::findOrFail($invitation->role_id);
            if (! in_array($role->name, Role::STAFF_ROLES, true)) {
                throw new RuntimeException("Invalid staff role associated with invitation: {$role->name}");
            }

            $user = User::create([
                'name' => $invitation->name,
                'email' => $invitation->email_normalized,
                'password' => Hash::make($userData['password']),
                'phone' => $userData['phone'] ?? null,
                'role_id' => $role->id,
                'is_active' => true,
            ]);

            // Mark consumed and scramble token_hash to eliminate replay
            $invitation->update([
                'accepted_at' => now(),
                'token_hash' => hash('sha256', $tokenHash . '_consumed_' . microtime(true)),
            ]);

            AuditLog::record(
                'staff.invitation_accepted',
                $user,
                null,
                [
                    'invitation_id' => $invitation->id,
                    'email' => $invitation->email_normalized,
                    'role' => $role->name,
                ],
                $user->id
            );

            return $user;
        }, 3);
    }

    /**
     * Deactivate a staff member with guaranteed last-active-Owner protection.
     */
    public function deactivateStaff(User $actor, User $targetStaff): User
    {
        $this->assertActiveOwner($actor);

        return DB::transaction(function () use ($actor, $targetStaff) {
            // Acquire exclusive lock on the stable Owner role record to serialize concurrent operations
            $ownerRole = Role::where('name', Role::OWNER)->lockForUpdate()->firstOrFail();

            // P1: Authoritatively verify acting user is still an active Owner inside transaction lock
            /** @var User $actingOwner */
            $actingOwner = User::where('id', $actor->id)->lockForUpdate()->firstOrFail();
            if (! $actingOwner->isOwner() || ! $actingOwner->is_active) {
                throw new AuthorizationException('Actor is no longer an active Business Owner.');
            }

            /** @var User $target */
            $target = User::where('id', $targetStaff->id)->lockForUpdate()->firstOrFail();

            if (! $target->isStaff()) {
                throw new RuntimeException('Only staff accounts can be deactivated through staff administration.');
            }

            // Central Invariant: Never deactivate the last active Owner
            if ($target->role_id === $ownerRole->id && $target->is_active) {
                $activeOwnersCount = User::where('role_id', $ownerRole->id)
                    ->where('is_active', true)
                    ->count();

                if ($activeOwnersCount <= 1) {
                    throw new RuntimeException('Cannot deactivate the last active Owner. ASATECHUB must retain at least one active Owner at all times.');
                }
            }

            $target->update([
                'is_active' => false,
                'deactivated_at' => now(),
                'remember_token' => null,
            ]);

            // Purge database sessions for the target user where session table exists
            try {
                DB::table('sessions')->where('user_id', $target->id)->delete();
            } catch (\Throwable) {
                // Ignore if sessions table not configured or non-database driver
            }

            AuditLog::record(
                'staff.deactivated',
                $target,
                ['is_active' => true],
                ['is_active' => false],
                $actor->id
            );

            return $target->fresh();
        }, 3);
    }

    /**
     * Reactivate a previously deactivated staff member.
     */
    public function reactivateStaff(User $actor, User $targetStaff): User
    {
        $this->assertActiveOwner($actor);

        return DB::transaction(function () use ($actor, $targetStaff) {
            /** @var User $target */
            $target = User::where('id', $targetStaff->id)->lockForUpdate()->firstOrFail();

            if (! $target->isStaff()) {
                throw new RuntimeException('Customer accounts cannot be activated as staff members.');
            }

            $target->update([
                'is_active' => true,
                'deactivated_at' => null,
            ]);

            AuditLog::record(
                'staff.reactivated',
                $target,
                ['is_active' => false],
                ['is_active' => true],
                $actor->id
            );

            return $target->fresh();
        }, 3);
    }

    /**
     * Reassign a staff member's role with last-active-Owner concurrency protection.
     */
    public function reassignRole(User $actor, User $targetStaff, int $newRoleId): User
    {
        $this->assertActiveOwner($actor);

        $newRole = Role::findOrFail($newRoleId);
        if (! in_array($newRole->name, Role::STAFF_ROLES, true)) {
            throw ValidationException::withMessages([
                'role_id' => ['The specified role is not an authorized staff role.'],
            ]);
        }

        return DB::transaction(function () use ($actor, $targetStaff, $newRole) {
            // Lock Owner role row to serialize role changes
            $ownerRole = Role::where('name', Role::OWNER)->lockForUpdate()->firstOrFail();

            // P1: Authoritatively verify acting user is still an active Owner inside transaction lock
            /** @var User $actingOwner */
            $actingOwner = User::where('id', $actor->id)->lockForUpdate()->firstOrFail();
            if (! $actingOwner->isOwner() || ! $actingOwner->is_active) {
                throw new AuthorizationException('Actor is no longer an active Business Owner.');
            }

            /** @var User $target */
            $target = User::where('id', $targetStaff->id)->lockForUpdate()->firstOrFail();

            if (! $target->isStaff()) {
                throw new RuntimeException('Customer accounts cannot be promoted to staff by role reassignment.');
            }

            // Invariant: If target is active Owner and being demoted to non-Owner role, check remaining active Owners
            if ($target->role_id === $ownerRole->id && $newRole->id !== $ownerRole->id && $target->is_active) {
                $activeOwnersCount = User::where('role_id', $ownerRole->id)
                    ->where('is_active', true)
                    ->count();

                if ($activeOwnersCount <= 1) {
                    throw new RuntimeException('Cannot demote the last active Owner. ASATECHUB must retain at least one active Owner at all times.');
                }
            }

            $oldRoleName = $target->role?->name;

            $target->update([
                'role_id' => $newRole->id,
                'remember_token' => null,
            ]);

            // Invalidate existing sessions
            try {
                DB::table('sessions')->where('user_id', $target->id)->delete();
            } catch (\Throwable) {
                // Ignore if sessions table not configured
            }

            AuditLog::record(
                'staff.role_reassigned',
                $target,
                ['role' => $oldRoleName],
                ['role' => $newRole->name],
                $actor->id
            );

            return $target->fresh(['role']);
        });
    }

    /**
     * Revoke an active staff invitation.
     */
    public function revokeInvitation(User $actor, int $invitationId): StaffInvitation
    {
        $this->assertActiveOwner($actor);

        return DB::transaction(function () use ($actor, $invitationId) {
            // P1: Authoritatively verify acting user is still an active Owner inside transaction lock
            /** @var User $actingOwner */
            $actingOwner = User::where('id', $actor->id)->lockForUpdate()->firstOrFail();
            if (! $actingOwner->isOwner() || ! $actingOwner->is_active) {
                throw new AuthorizationException('Actor is no longer an active Business Owner.');
            }

            /** @var StaffInvitation $invitation */
            $invitation = StaffInvitation::where('id', $invitationId)->lockForUpdate()->firstOrFail();

            if ($invitation->accepted_at !== null) {
                throw new RuntimeException('Cannot revoke an invitation that has already been accepted.');
            }

            if ($invitation->revoked_at !== null) {
                return $invitation;
            }

            $invitation->update([
                'revoked_at' => now(),
                'revoked_by_staff_id' => $actor->id,
            ]);

            AuditLog::record(
                'staff.invitation_revoked',
                $invitation,
                null,
                [
                    'invitation_id' => $invitation->id,
                    'email' => $invitation->email,
                ],
                $actor->id
            );

            return $invitation->fresh();
        });
    }

    /**
     * Resend an invitation, revoking the prior token and issuing a fresh 72-hour token.
     *
     * @return array{invitation: StaffInvitation, token: string}
     */
    public function resendInvitation(User $actor, int $invitationId): array
    {
        $this->assertActiveOwner($actor);
        $this->assertMailTransportPermitted();

        return DB::transaction(function () use ($actor, $invitationId) {
            // P1: Authoritatively verify acting user is still an active Owner inside transaction lock
            /** @var User $actingOwner */
            $actingOwner = User::where('id', $actor->id)->lockForUpdate()->firstOrFail();
            if (! $actingOwner->isOwner() || ! $actingOwner->is_active) {
                throw new AuthorizationException('Actor is no longer an active Business Owner.');
            }

            /** @var StaffInvitation $invitation */
            $invitation = StaffInvitation::where('id', $invitationId)->lockForUpdate()->firstOrFail();

            if ($invitation->accepted_at !== null) {
                throw new RuntimeException('Cannot resend an invitation that has already been accepted.');
            }

            // Revoke the old invitation
            $invitation->update([
                'revoked_at' => now(),
                'revoked_by_staff_id' => $actor->id,
            ]);

            // P0: Also revoke any other outstanding unaccepted/unrevoked invitations for this email
            $otherPending = StaffInvitation::where('email_normalized', $invitation->email_normalized)
                ->where('id', '!=', $invitation->id)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->lockForUpdate()
                ->get();

            foreach ($otherPending as $op) {
                $op->update([
                    'revoked_at' => now(),
                    'revoked_by_staff_id' => $actor->id,
                ]);
            }

            $rawToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $rawToken);
            $expiresAt = now()->addHours(72);

            $newInvitation = StaffInvitation::create([
                'name' => $invitation->name,
                'email' => $invitation->email,
                'email_normalized' => $invitation->email_normalized,
                'role_id' => $invitation->role_id,
                'token_hash' => $tokenHash,
                'invited_by_staff_id' => $actor->id,
                'expires_at' => $expiresAt,
            ]);

            AuditLog::record(
                'staff.invitation_resent',
                $newInvitation,
                ['previous_invitation_id' => $invitation->id],
                [
                    'new_invitation_id' => $newInvitation->id,
                    'email' => $newInvitation->email,
                    'expires_at' => $expiresAt->toIso8601String(),
                ],
                $actor->id
            );

            // P1 Commit-Safe Delivery: Dispatch mail strictly after the transaction commits successfully
            DB::afterCommit(function () use ($newInvitation, $rawToken) {
                Mail::to($newInvitation->email)->send(new StaffInvitationMail($newInvitation, $rawToken));
            });

            return [
                'invitation' => $newInvitation,
                'token' => $rawToken,
            ];
        });
    }

    /**
     * Enforce that the acting user is an active Owner.
     */
    protected function assertActiveOwner(User $user): void
    {
        if (! $user->isOwner() || ! $user->is_active) {
            throw new AuthorizationException('This action requires an active Business Owner account.');
        }
    }

    /**
     * Enforce DEC-P2-12: Prohibit log mailer and real SMTP for staff invitation bearer tokens.
     */
    protected function assertMailTransportPermitted(): void
    {
        // If Mail::fake() is active in automated testing, transport is safely intercepted
        if (Mail::getFacadeRoot() instanceof \Illuminate\Support\Testing\Fakes\MailFake) {
            return;
        }

        $defaultMailer = config('mail.default');

        // DEC-P2-12: Delivering bearer tokens via the log mailer is strictly prohibited
        if ($defaultMailer === 'log') {
            throw new RuntimeException('DEC-P2-12 violation: Delivering staff invitation bearer tokens via the Laravel log mailer is strictly prohibited to prevent token leakage in log files. Use loopback Mailpit (127.0.0.1:1025) or Mail::fake() in tests.');
        }

        // DEC-P2-12: Real external SMTP is strictly prohibited during local development
        if ($defaultMailer === 'smtp') {
            $host = config('mail.mailers.smtp.host');
            if (! in_array($host, ['127.0.0.1', 'localhost'], true)) {
                throw new RuntimeException("DEC-P2-12 violation: Real SMTP delivery to external host '{$host}' is strictly prohibited during local development. Only loopback Mailpit (127.0.0.1:1025) is authorized.");
            }
        }
    }
}

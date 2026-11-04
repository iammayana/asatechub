<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class StaffPolicy
{
    /**
     * Determine whether the user can view the staff management directory.
     */
    public function viewAny(User $user): bool
    {
        return $user->isOwner() && $user->is_active;
    }

    /**
     * Determine whether the user can view a specific staff member.
     */
    public function view(User $user, User $targetStaff): bool
    {
        return $user->isOwner() && $user->is_active;
    }

    /**
     * Determine whether the user can issue a staff invitation.
     */
    public function invite(User $user): bool
    {
        return $user->isOwner() && $user->is_active;
    }

    /**
     * Determine whether the user can reassign a staff member's role.
     */
    public function reassignRole(User $user, User $targetStaff): bool
    {
        return $user->isOwner() && $user->is_active;
    }

    /**
     * Determine whether the user can deactivate a staff account.
     */
    public function deactivate(User $user, User $targetStaff): bool
    {
        return $user->isOwner() && $user->is_active;
    }

    /**
     * Determine whether the user can reactivate a staff account.
     */
    public function reactivate(User $user, User $targetStaff): bool
    {
        return $user->isOwner() && $user->is_active;
    }

    /**
     * Determine whether the user can revoke an invitation.
     */
    public function revokeInvitation(User $user): bool
    {
        return $user->isOwner() && $user->is_active;
    }
}

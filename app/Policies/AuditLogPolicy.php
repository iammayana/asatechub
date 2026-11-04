<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class AuditLogPolicy
{
    /**
     * Determine whether the user can view audit log entries.
     */
    public function viewAny(User $user): bool
    {
        return $user->isStaff() && $user->is_active;
    }

    /**
     * Determine whether the user can export audit logs.
     */
    public function export(User $user): bool
    {
        return $user->is_active && ($user->isOwner() || $user->isSales());
    }
}

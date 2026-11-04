<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\StockAlert;
use App\Models\User;

class StockAlertPolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if (!$user->is_active) {
            return false;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function view(User $user, StockAlert $alert): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function acknowledge(User $user, StockAlert $alert): bool
    {
        return $user->isOwner() || $user->isSales();
    }
}

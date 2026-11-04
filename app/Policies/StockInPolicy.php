<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\StockIn;
use App\Models\User;

class StockInPolicy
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

    public function view(User $user, StockIn $stockIn): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function create(User $user): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function approve(User $user, StockIn $stockIn): bool
    {
        return $user->isOwner();
    }

    public function reject(User $user, StockIn $stockIn): bool
    {
        return $user->isOwner();
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\StockCount;
use App\Models\User;

class StockCountPolicy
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

    public function view(User $user, StockCount $stockCount): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function create(User $user): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function submit(User $user, StockCount $stockCount): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function approve(User $user, StockCount $stockCount): bool
    {
        return $user->isOwner();
    }

    public function reject(User $user, StockCount $stockCount): bool
    {
        return $user->isOwner();
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Inventory;
use App\Models\User;

class InventoryPolicy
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

    public function view(User $user, Inventory $inventory): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function adjust(User $user): bool
    {
        return $user->isOwner();
    }

    public function restock(User $user): bool
    {
        return $user->isOwner() || $user->isSales();
    }
}

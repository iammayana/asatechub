<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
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
        return $user->isStaff();
    }

    public function view(User $user, Product $product): bool
    {
        return $user->isStaff();
    }

    public function create(User $user): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function update(User $user, Product $product): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function updatePrice(User $user, Product $product): bool
    {
        return $user->isOwner();
    }

    public function updateCost(User $user, Product $product): bool
    {
        return $user->isOwner();
    }

    public function publish(User $user, Product $product): bool
    {
        return $user->isOwner();
    }

    public function unpublish(User $user, Product $product): bool
    {
        return $user->isOwner();
    }

    public function archive(User $user, Product $product): bool
    {
        return $user->isOwner();
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->isOwner();
    }
}

<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class ReportPolicy
{
    /**
     * Determine whether the user can view sales reports.
     */
    public function viewSales(User $user): bool
    {
        return $user->is_active && ($user->isOwner() || $user->isSales());
    }

    /**
     * Determine whether the user can view order fulfilment status reports.
     */
    public function viewOrders(User $user): bool
    {
        return $user->is_active && ($user->isOwner() || $user->isSales());
    }

    /**
     * Determine whether the user can view payment verification reports.
     */
    public function viewPayments(User $user): bool
    {
        return $user->is_active && ($user->isOwner() || $user->isSales());
    }

    /**
     * Determine whether the user can view low-stock inventory reports.
     */
    public function viewLowStock(User $user): bool
    {
        return $user->is_active && ($user->isOwner() || $user->isSales());
    }

    /**
     * Determine whether the user can view cost and margin financial reports.
     * STRICTLY OWNER ONLY.
     */
    public function viewCostMargin(User $user): bool
    {
        return $user->is_active && $user->isOwner();
    }
}

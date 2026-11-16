<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ServiceJob;
use App\Models\User;

class ServiceJobPolicy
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

    public function view(User $user, ServiceJob $job): bool
    {
        if ($user->isOwner() || $user->isSales()) {
            return true;
        }

        if ($user->isTechnician()) {
            return $job->assigned_technician_id === $user->id;
        }

        return $job->customer_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function update(User $user, ServiceJob $job): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function assignTechnician(User $user, ServiceJob $job): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function intake(User $user, ServiceJob $job): bool
    {
        return $user->isOwner() || $user->isSales();
    }

    public function updateStatus(User $user, ServiceJob $job): bool
    {
        if ($user->isOwner() || $user->isSales()) {
            return true;
        }

        if ($user->isTechnician()) {
            return $job->assigned_technician_id === $user->id;
        }

        return false;
    }

    public function viewPhotos(User $user, ServiceJob $job): bool
    {
        if ($user->isOwner() || $user->isSales()) {
            return true;
        }

        if ($user->isTechnician()) {
            return $job->assigned_technician_id === $user->id;
        }

        return false;
    }
}

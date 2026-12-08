<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vehicle;

class VehiclePolicy
{
    public function before(User $user, string $ability): ?bool
    {
        if (! $user->isActive()) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return null;
    }

    public function viewAny(User $user): bool
    {
        return $user->hasPermission('manage_own_vehicles');
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        return (int) $vehicle->user_id === (int) $user->id
            && $user->hasPermission('manage_own_vehicles');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('manage_own_vehicles');
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return (int) $vehicle->user_id === (int) $user->id
            && $user->hasPermission('manage_own_vehicles');
    }

    public function delete(User $user, Vehicle $vehicle): bool
    {
        return (int) $vehicle->user_id === (int) $user->id
            && $user->hasPermission('manage_own_vehicles');
    }
}

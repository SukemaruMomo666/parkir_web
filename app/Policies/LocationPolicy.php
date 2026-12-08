<?php

namespace App\Policies;

use App\Models\Location;
use App\Models\User;

class LocationPolicy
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
        return $user->isVendor() || $user->isDriver() || $user->hasPermission('manage_all_locations');
    }

    public function view(User $user, Location $location): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        if ($user->isVendor()) {
            return $user->belongsToVendor($location->vendor_id)
                && (
                    $user->hasPermission('view_vendor_dashboard', $location->vendor_id)
                    || $user->hasPermission('manage_locations', $location->vendor_id)
                );
        }

        return $user->isDriver()
            && $location->status === 'operational'
            && $user->hasPermission('search_locations');
    }

    public function create(User $user): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        $vendorId = $user->resolvedVendorId();

        return $user->isVendor()
            && $vendorId !== null
            && $user->hasPermission('manage_locations', $vendorId);
    }

    public function update(User $user, Location $location): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($location->vendor_id)
            && $user->hasPermission('manage_locations', $location->vendor_id);
    }

    public function delete(User $user, Location $location): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($location->vendor_id)
            && $user->hasPermission('manage_locations', $location->vendor_id);
    }
}

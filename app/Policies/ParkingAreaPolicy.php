<?php

namespace App\Policies;

use App\Models\ParkingArea;
use App\Models\User;

class ParkingAreaPolicy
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
        return $user->isVendor() || $user->hasPermission('manage_all_locations');
    }

    public function view(User $user, ParkingArea $area): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($area->vendor_id)
            && (
                $user->hasPermission('manage_parking_areas', $area->vendor_id)
                || $user->hasPermission('manage_locations', $area->vendor_id)
                || $user->hasPermission('view_vendor_dashboard', $area->vendor_id)
            );
    }

    public function create(User $user): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        $vendorId = $user->resolvedVendorId();

        return $user->isVendor()
            && $vendorId !== null
            && (
                $user->hasPermission('manage_parking_areas', $vendorId)
                || $user->hasPermission('manage_locations', $vendorId)
            );
    }

    public function update(User $user, ParkingArea $area): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($area->vendor_id)
            && (
                $user->hasPermission('manage_parking_areas', $area->vendor_id)
                || $user->hasPermission('manage_locations', $area->vendor_id)
            );
    }

    public function delete(User $user, ParkingArea $area): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($area->vendor_id)
            && (
                $user->hasPermission('manage_parking_areas', $area->vendor_id)
                || $user->hasPermission('manage_locations', $area->vendor_id)
            );
    }
}

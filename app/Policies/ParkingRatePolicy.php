<?php

namespace App\Policies;

use App\Models\ParkingRate;
use App\Models\User;

class ParkingRatePolicy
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

    public function view(User $user, ParkingRate $rate): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($rate->vendor_id)
            && (
                $user->hasPermission('manage_parking_rates', $rate->vendor_id)
                || $user->hasPermission('view_vendor_dashboard', $rate->vendor_id)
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
            && $user->hasPermission('manage_parking_rates', $vendorId);
    }

    public function update(User $user, ParkingRate $rate): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($rate->vendor_id)
            && $user->hasPermission('manage_parking_rates', $rate->vendor_id);
    }

    public function delete(User $user, ParkingRate $rate): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($rate->vendor_id)
            && $user->hasPermission('manage_parking_rates', $rate->vendor_id);
    }
}

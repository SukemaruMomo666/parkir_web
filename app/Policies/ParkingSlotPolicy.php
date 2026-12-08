<?php

namespace App\Policies;

use App\Models\ParkingSlot;
use App\Models\User;

class ParkingSlotPolicy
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

    public function view(User $user, ParkingSlot $slot): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($slot->vendor_id)
            && (
                $user->hasPermission('manage_parking_slots', $slot->vendor_id)
                || $user->hasPermission('manage_parking_areas', $slot->vendor_id)
                || $user->hasPermission('view_vendor_dashboard', $slot->vendor_id)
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
                $user->hasPermission('manage_parking_slots', $vendorId)
                || $user->hasPermission('manage_parking_areas', $vendorId)
            );
    }

    public function update(User $user, ParkingSlot $slot): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($slot->vendor_id)
            && (
                $user->hasPermission('manage_parking_slots', $slot->vendor_id)
                || $user->hasPermission('manage_parking_areas', $slot->vendor_id)
            );
    }

    public function delete(User $user, ParkingSlot $slot): bool
    {
        if ($user->hasPermission('manage_all_locations')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($slot->vendor_id)
            && $user->hasPermission('manage_parking_slots', $slot->vendor_id);
    }
}

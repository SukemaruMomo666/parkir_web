<?php

namespace App\Policies;

use App\Models\ParkingGate;
use App\Models\User;

class ParkingGatePolicy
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
        return $user->isVendor() || $user->hasPermission('manage_platform_iot');
    }

    public function view(User $user, ParkingGate $gate): bool
    {
        if ($user->hasPermission('manage_platform_iot')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($gate->vendor_id)
            && (
                $user->hasPermission('manage_gates', $gate->vendor_id)
                || $user->hasPermission('open_gate', $gate->vendor_id)
                || $user->hasPermission('view_vendor_dashboard', $gate->vendor_id)
            );
    }

    public function create(User $user): bool
    {
        $vendorId = $user->resolvedVendorId();

        return $user->isVendor()
            && $vendorId !== null
            && $user->hasPermission('manage_gates', $vendorId);
    }

    public function update(User $user, ParkingGate $gate): bool
    {
        return $user->isVendor()
            && $user->belongsToVendor($gate->vendor_id)
            && $user->hasPermission('manage_gates', $gate->vendor_id);
    }

    public function control(User $user, ParkingGate $gate): bool
    {
        if ($user->hasPermission('open_gate') && $user->isPlatformStaff()) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($gate->vendor_id)
            && $user->hasPermission('open_gate', $gate->vendor_id);
    }

    public function delete(User $user, ParkingGate $gate): bool
    {
        return $user->isVendor()
            && $user->belongsToVendor($gate->vendor_id)
            && $user->hasPermission('manage_gates', $gate->vendor_id);
    }
}

<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vendor;

class VendorPolicy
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
        return $user->hasPermission('manage_vendors') || $user->isVendor();
    }

    public function view(User $user, Vendor $vendor): bool
    {
        return $user->isVendor()
            && $user->belongsToVendor($vendor)
            && $user->hasPermission('view_vendor_dashboard', $vendor->id);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('manage_vendors');
    }

    public function update(User $user, Vendor $vendor): bool
    {
        return $user->isVendor()
            && $user->belongsToVendor($vendor)
            && $user->hasPermission('manage_vendor_profile', $vendor->id);
    }

    public function delete(User $user, Vendor $vendor): bool
    {
        return $user->hasPermission('manage_vendors');
    }
}

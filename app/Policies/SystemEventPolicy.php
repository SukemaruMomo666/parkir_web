<?php

namespace App\Policies;

use App\Models\SystemEvent;
use App\Models\User;

class SystemEventPolicy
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
        return $user->isVendor()
            && (
                $user->hasPermission('view_vendor_dashboard', $user->resolvedVendorId())
                || $user->hasPermission('view_parking_sessions', $user->resolvedVendorId())
                || $user->hasPermission('manage_iot_devices', $user->resolvedVendorId())
            );
    }

    public function view(User $user, SystemEvent $event): bool
    {
        if (! $user->isVendor()) {
            return false;
        }

        return $event->vendor_id !== null
            && $user->belongsToVendor((int) $event->vendor_id)
            && $this->viewAny($user);
    }
}

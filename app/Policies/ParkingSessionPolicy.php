<?php

namespace App\Policies;

use App\Models\ParkingSession;
use App\Models\User;

class ParkingSessionPolicy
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
        return $user->isVendor() || $user->isDriver();
    }

    public function create(User $user, ?int $vendorId = null): bool
    {
        if (! $user->isVendor()) {
            return false;
        }

        $targetVendorId = $vendorId ?? $user->resolvedVendorId();

        return $targetVendorId !== null
            && $user->belongsToVendor($targetVendorId)
            && $user->hasPermission('manage_parking_sessions', $targetVendorId);
    }

    public function view(User $user, ParkingSession $session): bool
    {
        if ($user->isVendor()) {
            return $user->belongsToVendor($session->vendor_id)
                && (
                    $user->hasPermission('view_parking_sessions', $session->vendor_id)
                    || $user->hasPermission('manage_parking_sessions', $session->vendor_id)
                );
        }

        return $session->user_id !== null
            && (int) $session->user_id === (int) $user->id
            && $user->hasPermission('view_own_sessions');
    }

    public function update(User $user, ParkingSession $session): bool
    {
        return $user->isVendor()
            && $user->belongsToVendor($session->vendor_id)
            && $user->hasPermission('manage_parking_sessions', $session->vendor_id);
    }

    public function calculate(User $user, ParkingSession $session): bool
    {
        if ($user->isVendor()) {
            return $user->belongsToVendor($session->vendor_id)
                && $user->hasPermission('manage_parking_sessions', $session->vendor_id);
        }

        return $session->user_id !== null
            && (int) $session->user_id === (int) $user->id
            && $user->hasPermission('view_own_sessions');
    }

    public function exit(User $user, ParkingSession $session): bool
    {
        if ($user->isVendor()) {
            return $user->belongsToVendor($session->vendor_id)
                && $user->hasPermission('manage_parking_sessions', $session->vendor_id);
        }

        return $session->user_id !== null
            && (int) $session->user_id === (int) $user->id
            && $user->hasPermission('view_own_sessions');
    }

    public function correctPlate(User $user, ParkingSession $session): bool
    {
        return $user->isVendor()
            && $user->belongsToVendor($session->vendor_id)
            && $user->hasPermission('manage_parking_sessions', $session->vendor_id);
    }

    public function delete(User $user, ParkingSession $session): bool
    {
        return false;
    }
}

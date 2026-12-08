<?php

namespace App\Policies;

use App\Models\AnprRecognition;
use App\Models\User;

class AnprRecognitionPolicy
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
            || $user->isDriver()
            || $user->hasPermission('manage_platform_iot');
    }

    public function view(User $user, AnprRecognition $recognition): bool
    {
        if ($user->hasPermission('manage_platform_iot')) {
            return true;
        }

        if ($user->isVendor() && $user->belongsToVendor($recognition->vendor_id)) {
            return $user->hasPermission('view_parking_sessions', $recognition->vendor_id)
                || $user->hasPermission('manage_parking_sessions', $recognition->vendor_id)
                || $user->hasPermission('manage_iot_devices', $recognition->vendor_id)
                || $user->hasPermission('manage_gates', $recognition->vendor_id);
        }

        if ($user->isDriver()) {
            if ($recognition->vehicle && (int) $recognition->vehicle->user_id === (int) $user->id) {
                return true;
            }
            if ($recognition->parkingSession && (int) $recognition->parkingSession->user_id === (int) $user->id) {
                return true;
            }
            if (! empty($recognition->plate_key)) {
                return $user->vehicles()
                    ->where('plate_normalized', $recognition->plate_key)
                    ->exists();
            }
        }

        return false;
    }

    public function review(User $user, AnprRecognition $recognition): bool
    {
        if ($user->hasPermission('manage_platform_iot')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($recognition->vendor_id)
            && (
                $user->hasPermission('manage_iot_devices', $recognition->vendor_id)
                || $user->hasPermission('manage_gates', $recognition->vendor_id)
                || $user->hasPermission('manage_parking_sessions', $recognition->vendor_id)
                || $user->hasPermission('open_gate', $recognition->vendor_id)
            );
    }
}

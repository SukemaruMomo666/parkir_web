<?php

namespace App\Policies;

use App\Models\IoTDevice;
use App\Models\User;

class IoTDevicePolicy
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

    public function view(User $user, IoTDevice $device): bool
    {
        if ($user->hasPermission('manage_platform_iot')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($device->vendor_id)
            && $user->hasPermission('manage_iot_devices', $device->vendor_id);
    }

    public function create(User $user): bool
    {
        $vendorId = $user->resolvedVendorId();

        return $user->isVendor()
            && $vendorId !== null
            && $user->hasPermission('manage_iot_devices', $vendorId);
    }

    public function update(User $user, IoTDevice $device): bool
    {
        if ($user->hasPermission('manage_platform_iot')) {
            return true;
        }

        return $user->isVendor()
            && $user->belongsToVendor($device->vendor_id)
            && $user->hasPermission('manage_iot_devices', $device->vendor_id);
    }

    public function delete(User $user, IoTDevice $device): bool
    {
        return $user->isVendor()
            && $user->belongsToVendor($device->vendor_id)
            && $user->hasPermission('manage_iot_devices', $device->vendor_id);
    }

    public function manageCredentials(User $user, IoTDevice $device): bool
    {
        return $this->update($user, $device);
    }
}

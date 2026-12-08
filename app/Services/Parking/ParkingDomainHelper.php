<?php

namespace App\Services\Parking;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class ParkingDomainHelper
{
    public static function canManageAllLocations(User $actor): bool
    {
        return $actor->isSuperAdmin() || $actor->hasPermission('manage_all_locations');
    }

    public static function scopeQueryForActor(Builder $query, User $actor, bool $allowDriverPublic = false): Builder
    {
        if (self::canManageAllLocations($actor)) {
            return $query->withoutVendorScope();
        }

        if ($actor->isVendor()) {
            $vendorId = $actor->resolvedVendorId();
            if ($vendorId === null) {
                return $query->withoutVendorScope()->whereRaw('1 = 0');
            }

            return $query->withoutVendorScope()->where($query->getModel()->getTable() . '.vendor_id', $vendorId);
        }

        if ($allowDriverPublic && $actor->isDriver()) {
            return $query->withoutVendorScope()->where($query->getModel()->getTable() . '.status', 'operational');
        }

        return $query->withoutVendorScope()->whereRaw('1 = 0');
    }

    public static function resolveCreateVendorId(User $actor, ?int $requestedVendorId = null): int
    {
        if (self::canManageAllLocations($actor)) {
            $target = $requestedVendorId ?: $actor->resolvedVendorId();
            if (! $target) {
                throw ValidationException::withMessages([
                    'vendor_id' => ['Vendor tenant is required when creating a facility as platform administrator.'],
                ]);
            }

            return $target;
        }

        $vendorId = $actor->resolvedVendorId();
        if (! $vendorId) {
            throw ValidationException::withMessages([
                'vendor_id' => ['No active vendor organization is associated with your account.'],
            ]);
        }

        return $vendorId;
    }

    public static function normalizeLocationStatus(string $status): string
    {
        $map = [
            'optimal' => 'operational',
            'operational' => 'operational',
            'attention required' => 'attention',
            'attention' => 'attention',
            'maintenance' => 'maintenance',
            'under maintenance' => 'maintenance',
            'inactive' => 'inactive',
            'suspended' => 'suspended',
            'closed' => 'inactive',
        ];

        $key = strtolower(trim($status));

        return $map[$key] ?? (array_key_exists($key, config('parking.location_statuses', [])) ? $key : 'operational');
    }

    public static function locationVendorLabel(string $status): string
    {
        return match (strtolower($status)) {
            'operational', 'optimal' => 'Optimal',
            'attention' => 'Attention Required',
            'maintenance' => 'Maintenance',
            'suspended' => 'Suspended',
            default => 'Inactive',
        };
    }

    public static function locationAdminLabel(string $status): string
    {
        return match (strtolower($status)) {
            'operational', 'optimal' => 'Operational',
            'attention' => 'Attention Required',
            'maintenance' => 'Maintenance',
            'suspended' => 'Suspended',
            default => 'Inactive',
        };
    }

    public static function normalizeAreaStatus(string $status): string
    {
        $key = strtolower(trim($status));

        return match ($key) {
            'optimal', 'active', 'operational' => 'active',
            'maintenance', 'attention', 'attention required' => 'maintenance',
            default => 'inactive',
        };
    }

    public static function areaVendorLabel(string $status): string
    {
        return match (strtolower($status)) {
            'active', 'optimal', 'operational' => 'Optimal',
            'maintenance' => 'Maintenance',
            default => 'Inactive',
        };
    }

    public static function normalizeSlotStatus(string $status): string
    {
        $key = strtolower(trim($status));

        return match ($key) {
            'available', 'operational' => 'available',
            'occupied' => 'occupied',
            'reserved' => 'reserved',
            'maintenance' => 'maintenance',
            'disabled', 'decommissioned', 'inactive' => 'disabled',
            default => 'available',
        };
    }

    public static function normalizeGateOperationalStatus(string $status): string
    {
        $key = strtolower(trim($status));

        return match ($key) {
            'operational', 'online', 'active', 'optimal' => 'operational',
            'maintenance' => 'maintenance',
            'fault', 'fault detected' => 'fault',
            'emergency open', 'emergency_open' => 'emergency_open',
            'inactive', 'disabled', 'offline' => 'inactive',
            default => 'operational',
        };
    }

    public static function gateOperationalLabel(string $status): string
    {
        return match (strtolower($status)) {
            'operational', 'online', 'active' => 'Operational',
            'maintenance' => 'Maintenance',
            'fault', 'fault detected' => 'Fault Detected',
            'emergency_open', 'emergency open' => 'Emergency Open',
            default => 'Inactive',
        };
    }

    public static function normalizeConnectionStatus(?string $status): string
    {
        $key = strtolower(trim((string) $status));

        return in_array($key, ['online', 'offline', 'degraded'], true) ? $key : 'offline';
    }

    public static function normalizeVehicleCategory(?string $category): string
    {
        $key = strtolower(trim((string) $category));
        if ($key === 'standard') {
            return 'car';
        }

        $allowed = array_keys(config('parking.vehicle_categories', []));

        return in_array($key, $allowed, true) ? $key : 'car';
    }
}

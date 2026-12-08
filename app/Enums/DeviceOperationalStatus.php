<?php

namespace App\Enums;

enum DeviceOperationalStatus: string
{
    case Active = 'active';
    case Inactive = 'inactive';
    case Maintenance = 'maintenance';
    case Disabled = 'disabled';
    case Fault = 'fault';
    case Decommissioned = 'decommissioned';

    public function isBlockedFromAuth(): bool
    {
        return in_array($this, [
            self::Inactive,
            self::Disabled,
            self::Decommissioned,
        ], true);
    }
}

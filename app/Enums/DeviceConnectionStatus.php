<?php

namespace App\Enums;

enum DeviceConnectionStatus: string
{
    case Online = 'online';
    case Offline = 'offline';
    case Degraded = 'degraded';
    case Unknown = 'unknown';
}

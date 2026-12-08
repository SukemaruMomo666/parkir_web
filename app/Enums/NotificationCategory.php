<?php

namespace App\Enums;

enum NotificationCategory: string
{
    case Parking = 'parking';
    case Session = 'session';
    case Payment = 'payment';
    case Reservation = 'reservation';
    case Vehicle = 'vehicle';
    case Gate = 'gate';
    case Iot = 'iot';
    case Security = 'security';
    case System = 'system';
    case Maintenance = 'maintenance';

    public function label(): string
    {
        return match ($this) {
            self::Parking, self::Session => 'Parking Sessions',
            self::Payment => 'Payments & Billing',
            self::Reservation => 'Reservations',
            self::Vehicle => 'Vehicles & ANPR',
            self::Gate => 'Barrier Gates',
            self::Iot => 'IoT Devices',
            self::Security => 'Security Alerts',
            self::System => 'Platform System',
            self::Maintenance => 'Maintenance',
        };
    }
}

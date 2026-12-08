<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Pending = 'pending';
    case AwaitingPayment = 'awaiting_payment';
    case PendingPayment = 'pending_payment';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case Completed = 'completed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    /**
     * Statuses that actively hold slot capacity / prevent conflicting reservations.
     *
     * @return list<string>
     */
    public static function activeHoldValues(): array
    {
        return [
            self::Pending->value,
            self::AwaitingPayment->value,
            self::PendingPayment->value,
            self::Confirmed->value,
            self::CheckedIn->value,
        ];
    }

    public function isActiveHold(): bool
    {
        return in_array($this, [
            self::Pending,
            self::AwaitingPayment,
            self::PendingPayment,
            self::Confirmed,
            self::CheckedIn,
        ], true);
    }

    public function isAwaitingPayment(): bool
    {
        return in_array($this, [
            self::Pending,
            self::AwaitingPayment,
            self::PendingPayment,
        ], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Completed,
            self::Expired,
            self::Cancelled,
            self::NoShow,
        ], true);
    }

    public function isCancellable(): bool
    {
        return in_array($this, [
            self::Pending,
            self::AwaitingPayment,
            self::PendingPayment,
            self::Confirmed,
        ], true);
    }
}

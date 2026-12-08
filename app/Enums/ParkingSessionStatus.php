<?php

namespace App\Enums;

enum ParkingSessionStatus: string
{
    case PendingEntry = 'pending_entry';
    case Active = 'active';
    case PaymentPending = 'payment_pending';
    case AwaitingPayment = 'awaiting_payment';
    case ExitAuthorized = 'exit_authorized';
    case PaidReadyExit = 'paid_ready_exit';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Exception = 'exception';
    case Flagged = 'flagged';

    /**
     * All statuses representing an open (non-terminal) parking session.
     *
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [
            self::PendingEntry->value,
            self::Active->value,
            self::PaymentPending->value,
            self::AwaitingPayment->value,
            self::ExitAuthorized->value,
            self::PaidReadyExit->value,
            self::Exception->value,
            self::Flagged->value,
        ];
    }

    public function isOpen(): bool
    {
        return ! $this->isTerminal();
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled], true);
    }

    public function isExitAuthorized(): bool
    {
        return in_array($this, [self::ExitAuthorized, self::PaidReadyExit], true);
    }
}

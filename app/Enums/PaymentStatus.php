<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Initiated = 'initiated';
    case AwaitingPayment = 'awaiting_payment';
    case Processing = 'processing';
    case Paid = 'paid';
    case Settled = 'settled';
    case Failed = 'failed';
    case Expired = 'expired';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';

    public function isPaid(): bool
    {
        return in_array($this, [self::Paid, self::Settled], true);
    }

    public function isPending(): bool
    {
        return in_array($this, [
            self::Pending,
            self::Initiated,
            self::AwaitingPayment,
            self::Processing,
        ], true);
    }

    public function isTerminalFailure(): bool
    {
        return in_array($this, [self::Failed, self::Expired], true);
    }
}

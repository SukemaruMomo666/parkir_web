<?php

namespace App\Enums;

enum GateCommandStatus: string
{
    // Legacy aliases preserved for Phase 2–6 compatibility
    case Queued = 'queued';
    case Sent = 'sent';

    // Phase 7 full Gate Command lifecycle statuses
    case Pending = 'pending';
    case Delivered = 'delivered';
    case Acknowledged = 'acknowledged';
    case Executing = 'executing';
    case Executed = 'executed';
    case Failed = 'failed';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /** @return list<string> */
    public static function pollableValues(): array
    {
        return [
            self::Pending->value,
            self::Queued->value,
            self::Delivered->value,
            self::Sent->value,
        ];
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Executed,
            self::Failed,
            self::Expired,
            self::Cancelled,
        ], true);
    }
}

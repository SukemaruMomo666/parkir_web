<?php

namespace App\Console\Commands;

use App\Services\Notification\EventCenterService;
use Illuminate\Console\Command;

class CheckOfflineDevicesCommand extends Command
{
    protected $signature = 'iot:check-offline {--vendor_id= : Limit offline scan to one vendor}';

    protected $description = 'Detect offline IoT devices past heartbeat timeout and emit cooldown-deduplicated DEVICE_OFFLINE events.';

    public function handle(EventCenterService $eventCenter): int
    {
        $vendorOpt = $this->option('vendor_id');
        $vendorId = $vendorOpt !== null && is_numeric($vendorOpt) ? (int) $vendorOpt : null;

        $count = $eventCenter->detectOfflineDevicesAndEmit($vendorId);
        $this->info("Offline device scan complete: {$count} new DEVICE_OFFLINE event(s) emitted.");

        return self::SUCCESS;
    }
}

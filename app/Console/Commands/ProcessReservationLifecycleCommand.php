<?php

namespace App\Console\Commands;

use App\Services\Parking\ParkingAvailabilityService;
use Illuminate\Console\Command;

class ProcessReservationLifecycleCommand extends Command
{
    protected $signature = 'reservations:process-lifecycle {--location_id= : Limit lifecycle sweep to a single location ID}';

    protected $description = 'Expire unpaid timed-out reservations, mark overdue confirmed reservations as no_show, and release unused slots.';

    public function handle(ParkingAvailabilityService $availabilityService): int
    {
        $locationId = $this->option('location_id');
        $locFilter = $locationId !== null && is_numeric($locationId) ? (int) $locationId : null;

        $expired = $availabilityService->releaseExpiredReservations($locFilter);
        $noShow = $availabilityService->markNoShowReservations($locFilter);

        $this->info("Processed reservation lifecycle: {$expired} expired, {$noShow} marked as no_show.");

        return self::SUCCESS;
    }
}

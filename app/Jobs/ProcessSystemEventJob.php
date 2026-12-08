<?php

namespace App\Jobs;

use App\Enums\SystemEventStatus;
use App\Models\SystemEvent;
use App\Services\Notification\NotificationEngineService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessSystemEventJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [10, 30, 60];

    public function __construct(
        public readonly int $systemEventId,
    ) {}

    public function handle(NotificationEngineService $engine): void
    {
        $event = SystemEvent::withoutVendorScope()->find($this->systemEventId);
        if (! $event) {
            return;
        }

        try {
            $engine->dispatchForEvent($event);

            $event->update([
                'processing_status' => SystemEventStatus::Processed,
                'attempts' => $event->attempts + 1,
                'last_error' => null,
                'processed_at' => now(),
            ]);
        } catch (Throwable $e) {
            $event->update([
                'processing_status' => SystemEventStatus::Failed,
                'attempts' => $event->attempts + 1,
                'last_error' => mb_substr($e->getMessage(), 0, 500),
            ]);

            throw $e;
        }
    }
}

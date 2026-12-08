<?php

namespace App\Jobs;

use App\Enums\AnprProcessingStatus;
use App\Models\AnprCapture;
use App\Services\Anpr\AnprProcessingService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessAnprCaptureJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 15, 30];

    public int $timeout = 30;

    public function __construct(
        public int $captureId,
        public array $hints = [],
    ) {}

    public function handle(AnprProcessingService $processingService): void
    {
        $capture = AnprCapture::withoutVendorScope()->find($this->captureId);
        if (! $capture) {
            return;
        }

        $processingService->processCapture($capture, $this->hints);
    }

    public function failed(?Throwable $exception): void
    {
        $capture = AnprCapture::withoutVendorScope()->find($this->captureId);
        if ($capture) {
            $capture->update(['processing_status' => AnprProcessingStatus::Failed]);
        }
    }
}

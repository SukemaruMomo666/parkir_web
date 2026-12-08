<?php

namespace App\Console\Commands;

use App\Services\Anpr\AnprImageCaptureService;
use Illuminate\Console\Command;

class PruneExpiredAnprCapturesCommand extends Command
{
    protected $signature = 'anpr:prune-captures';

    protected $description = 'Delete expired ANPR captured vehicle image files according to storage retention policy.';

    public function handle(AnprImageCaptureService $captureService): int
    {
        $count = $captureService->pruneExpiredCaptures();
        $this->info("Pruned {$count} expired ANPR capture file(s).");

        return self::SUCCESS;
    }
}

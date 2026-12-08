<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProductionReadinessCheckCommand extends Command
{
    protected $signature = 'nusapark:readiness-check {--strict : Exit non-zero if any check produces WARN or FAIL}';

    protected $description = 'Audit NusaPark Laravel configuration, database, storage, and security readiness without printing secrets.';

    public function handle(): int
    {
        $isProd = app()->environment('production');
        $rows = [];
        $hasFail = false;
        $hasWarn = false;

        $record = function (string $check, string $status, string $detail) use (&$rows, &$hasFail, &$hasWarn): void {
            $rows[] = [$check, $status, $detail];
            if ($status === 'FAIL') {
                $hasFail = true;
            } elseif ($status === 'WARN') {
                $hasWarn = true;
            }
        };

        // 1. APP_ENV & APP_DEBUG
        $debug = (bool) config('app.debug');
        $record(
            'APP_ENV / APP_DEBUG',
            $isProd && $debug ? 'FAIL' : ($debug ? 'WARN' : 'PASS'),
            'env=' . app()->environment() . ', debug=' . ($debug ? 'true' : 'false')
        );

        // 2. APP_KEY presence (never print key value)
        $appKey = (string) config('app.key');
        $hasValidKey = $appKey !== '' && ! str_contains($appKey, 'REPLACE_WITH');
        $record(
            'APP_KEY',
            $hasValidKey ? 'PASS' : 'FAIL',
            $hasValidKey ? 'Configured (hidden)' : 'Missing or placeholder'
        );

        // 3. APP_URL HTTPS check
        $appUrl = (string) config('app.url');
        $isHttps = str_starts_with(strtolower($appUrl), 'https://');
        $record(
            'APP_URL',
            $isHttps ? 'PASS' : ($isProd ? 'FAIL' : 'WARN'),
            $appUrl !== '' ? $appUrl : 'Not configured'
        );

        // 4. Database connectivity
        try {
            DB::select('SELECT 1');
            $record('Database Connection', 'PASS', 'driver=' . config('database.default'));
        } catch (\Throwable $e) {
            $record('Database Connection', 'FAIL', 'Unable to query database (' . $e->getCode() . ')');
        }

        // 5. Session & Cookie security
        $secureCookie = (bool) config('session.secure');
        $record(
            'Session Cookie Security',
            $secureCookie ? 'PASS' : ($isProd ? 'FAIL' : 'WARN'),
            'driver=' . config('session.driver') . ', secure=' . ($secureCookie ? 'true' : 'false')
        );

        // 6. Queue & Cache drivers
        $queueConn = (string) config('queue.default');
        $cacheStore = (string) config('cache.default');
        $record(
            'Queue & Cache',
            $queueConn === 'sync' && $isProd ? 'WARN' : 'PASS',
            "queue={$queueConn}, cache={$cacheStore}"
        );

        // 7. Domain HMAC secrets (never print values)
        $ticketSecret = (string) config('payments.ticket_hmac_secret');
        $resQrSecret = (string) config('reservation.qr_hmac_secret');
        $gateway = (string) config('payments.default_gateway', 'sandbox');
        $webhookSecret = (string) config("payments.gateways.{$gateway}.webhook_secret");
        $defaultPlaceholders = [
            'nusapark-ticket-secret-key',
            'nusapark-reservation-secret-key',
            'nusapark-sandbox-webhook-secret',
        ];
        $usesDefaultDomainSecret = in_array($ticketSecret, $defaultPlaceholders, true)
            || in_array($resQrSecret, $defaultPlaceholders, true)
            || in_array($webhookSecret, $defaultPlaceholders, true)
            || $ticketSecret === ''
            || $resQrSecret === ''
            || $webhookSecret === '';

        $record(
            'Domain Signing Secrets',
            $usesDefaultDomainSecret ? ($isProd ? 'FAIL' : 'WARN') : 'PASS',
            $usesDefaultDomainSecret
                ? 'One or more HMAC secrets use default fallback or are empty (hidden)'
                : 'Configured (hidden)'
        );

        // 8. Writable storage & bootstrap/cache
        $writable = is_writable(storage_path()) && is_writable(base_path('bootstrap/cache'));
        $record(
            'Filesystem Permissions',
            $writable ? 'PASS' : 'FAIL',
            'storage writable=' . (is_writable(storage_path()) ? 'yes' : 'no')
                . ', bootstrap/cache writable=' . (is_writable(base_path('bootstrap/cache')) ? 'yes' : 'no')
        );

        $this->table(['Check', 'Status', 'Detail'], $rows);

        if ($hasFail) {
            $this->error('Readiness audit detected critical failures.');

            return self::FAILURE;
        }

        if ($this->option('strict') && $hasWarn) {
            $this->warn('Strict mode enabled and readiness warnings exist.');

            return self::FAILURE;
        }

        $this->info('NusaPark readiness check completed.');

        return self::SUCCESS;
    }
}

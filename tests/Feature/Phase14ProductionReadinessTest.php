<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class Phase14ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_01_security_headers_present_on_web_and_api_responses(): void
    {
        $web = $this->get('/login');
        $web->assertOk();
        $web->assertHeader('X-Content-Type-Options', 'nosniff');
        $web->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $web->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $web->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)');
        $web->assertHeaderMissing('Strict-Transport-Security');

        $api = $this->getJson('/api/v1/auth/me');
        $api->assertStatus(401);
        $api->assertHeader('X-Content-Type-Options', 'nosniff');
        $api->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_02_hsts_header_applied_when_production_and_https(): void
    {
        $originalEnv = app()->environment();
        app()->detectEnvironment(fn () => 'production');

        try {
            $res = $this->get('https://nusapark.id/up');
            $res->assertOk();
            $res->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        } finally {
            app()->detectEnvironment(fn () => $originalEnv);
        }
    }

    public function test_03_health_check_endpoint_returns_ok(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_04_readiness_check_command_runs_without_leaking_secrets(): void
    {
        config(['app.key' => 'base64:test-secret-key-should-never-be-printed']);
        config(['payments.ticket_hmac_secret' => 'super-secret-hmac-value']);

        $exitCode = Artisan::call('nusapark:readiness-check');
        $output = Artisan::output();

        $this->assertEquals(0, $exitCode);
        $this->assertStringContainsString('Database Connection', $output);
        $this->assertStringContainsString('APP_KEY', $output);
        $this->assertStringNotContainsString('test-secret-key-should-never-be-printed', $output);
        $this->assertStringNotContainsString('super-secret-hmac-value', $output);
    }

    public function test_05_gitignore_and_deployment_templates_exist_without_hardcoded_secrets(): void
    {
        $gitignore = file_get_contents(base_path('.gitignore'));
        $this->assertIsString($gitignore);
        foreach (['.env', '*.jks', '*.keystore', '/mobile/android/key.properties', '/mobile/android/app/google-services.json', '*.sql.gz', '*.sql.gz.enc'] as $pattern) {
            $this->assertStringContainsString($pattern, $gitignore);
        }

        $requiredFiles = [
            'deploy/nginx/nusapark.conf',
            'deploy/supervisor/nusapark-worker.conf',
            'deploy/cron/nusapark-cron',
            'scripts/deploy-production.sh',
            'scripts/backup-mysql.sh',
            'scripts/restore-mysql.sh',
            'scripts/rollback-production.sh',
            'desktop/src-tauri/tauri.prod.conf.json',
            'desktop/.env.production.example',
            'mobile/android/key.properties.example',
        ];

        foreach ($requiredFiles as $relPath) {
            $fullPath = base_path($relPath);
            $this->assertFileExists($fullPath, "Expected deployment artifact [{$relPath}] to exist.");
        }

        $nginx = file_get_contents(base_path('deploy/nginx/nusapark.conf'));
        $this->assertStringContainsString('root /var/www/nusapark/public;', $nginx);
        $this->assertStringContainsString('return 301 https://$host$request_uri;', $nginx);

        $tauriProd = json_decode((string) file_get_contents(base_path('desktop/src-tauri/tauri.prod.conf.json')), true);
        $csp = (string) ($tauriProd['app']['security']['csp'] ?? '');
        $this->assertStringContainsString('https://*', $csp);
        $this->assertStringNotContainsString('127.0.0.1', $csp);
        $this->assertStringNotContainsString('localhost', $csp);
    }
}

# Hostinger VPS / Cloud Deployment Guide (Phase 14)

**Status**: Procedure documented cleanly (**NOT TESTED** against a live Hostinger VPS from this local workspace).

## Recommended Stack (Hostinger KVM VPS — Ubuntu 24.04 LTS)
- **Web Server**: Nginx pointing `root` to `/var/www/nusapark/public`
- **PHP**: PHP 8.3 or 8.4 FPM (`php8.4-fpm`, `php8.4-mysql`, `php8.4-mbstring`, `php8.4-xml`, `php8.4-curl`, `php8.4-gd`, `php8.4-zip`, `php8.4-bcmath`)
- **TLS**: Let's Encrypt Certbot (`certbot --nginx`) forcing HTTPS redirect
- **Process Manager**: Supervisor for `queue:work`

## Deployment Steps
1. Upload/clone repository to `/var/www/nusapark` and copy `.env.production.example` to `.env`.
2. Fill secrets (`APP_KEY`, `DB_PASSWORD`, `PAYMENT_WEBHOOK_SECRET`, `PARKING_QR_SIGNING_KEY`, `RESERVATION_QR_SIGNING_KEY`, Google OAuth keys).
3. Run [`scripts/deploy-production.sh`](file:///c:/laragon/www/parkir_web/scripts/deploy-production.sh).
4. Add Laravel Scheduler cron entry for `www-data`:
   ```cron
   * * * * * cd /var/www/nusapark && php artisan schedule:run >> /dev/null 2>&1
   ```
5. Add Supervisor config (`/etc/supervisor/conf.d/nusapark-worker.conf`):
   ```ini
   [program:nusapark-worker]
   command=php /var/www/nusapark/artisan queue:work database --sleep=3 --tries=3 --max-time=3600
   autostart=true
   autorestart=true
   user=www-data
   numprocs=2
   redirect_stderr=true
   stdout_logfile=/var/www/nusapark/storage/logs/worker.log
   ```
6. Configure [`scripts/backup-mysql.sh`](file:///c:/laragon/www/parkir_web/scripts/backup-mysql.sh) in nightly cron and monitor `/up`.

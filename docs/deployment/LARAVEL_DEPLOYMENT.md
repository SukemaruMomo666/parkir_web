# Laravel 13 Production Deployment Guide

## 1. Environment & Konfigurasi Aman
1. Salin [`.env.production.example`](file:///c:/laragon/www/parkir_web/.env.production.example) ke `.env` di server target (tidak pernah di-commit ke Git).
2. Pastikan parameter kritikal:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://<domain>`
   - `APP_KEY` digenerate sekali dengan `php artisan key:generate` dan **tidak diganti** pada host yang sudah menyimpan data terenkripsi tanpa prosedur re-enkripsi.
   - `TRUSTED_PROXIES` diisi IP proxy/load balancer sah (bukan `*` sembarangan).
   - `CORS_ALLOWED_ORIGINS` berisi daftar domain eksplisit ([config/cors.php](file:///c:/laragon/www/parkir_web/config/cors.php)).
   - Isi secret produksi unik: `NUSAPARK_TICKET_SECRET`, `NUSAPARK_RESERVATION_QR_SECRET`, `NUSAPARK_SANDBOX_WEBHOOK_SECRET` (atau gateway live).
   - `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_ENCRYPT=true`.

## 2. Web Server (Nginx + PHP-FPM) & Document Root
- Gunakan template [deploy/nginx/nusapark.conf](file:///c:/laragon/www/parkir_web/deploy/nginx/nusapark.conf).
- **Document root wajib diarahkan ke `/var/www/nusapark/public`**, bukan root project.
- Dotfiles (`.env`, `.git`), `/storage/`, `/vendor/`, `/config/` diblokir dengan HTTP 404.
- HTTP port 80 dialihkan `301` ke HTTPS port 443.
- Batas upload `client_max_body_size 15M` dan timeout `60s`.

## 3. Queue Worker, Scheduler & Update Berulang
- Pasang [deploy/supervisor/nusapark-worker.conf](file:///c:/laragon/www/parkir_web/deploy/supervisor/nusapark-worker.conf) untuk memproses job notifikasi, event, ANPR, dan webhook secara asinkron.
- Pasang [deploy/cron/nusapark-cron](file:///c:/laragon/www/parkir_web/deploy/cron/nusapark-cron) agar `iot:check-offline`, `reservations:process-lifecycle`, dan `anpr:prune-captures` berjalan sesuai jadwal di [routes/console.php](file:///c:/laragon/www/parkir_web/routes/console.php).
- Jalankan rilis update berulang memakai [scripts/deploy-production.sh](file:///c:/laragon/www/parkir_web/scripts/deploy-production.sh):
  ```bash
  # Tanpa migrasi DB:
  HEALTHCHECK_URL=https://nusapark.example.com ./scripts/deploy-production.sh

  # Dengan migrasi DB (hanya setelah backup terverifikasi & disetujui):
  BACKUP_CONFIRMED=true RUN_MIGRATIONS=true HEALTHCHECK_URL=https://nusapark.example.com ./scripts/deploy-production.sh
  ```
- Jalankan `php artisan nusapark:readiness-check --strict` pada staging/production untuk memverifikasi konfigurasi sebelum membuka trafik publik.

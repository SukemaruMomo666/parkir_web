# NusaPark Server Requirements & Hosting Compatibility

## 1. Audit Spesifikasi Perangkat Lunak (Dari Repository)
- **PHP**: Minimum `^8.3` ([composer.json](file:///c:/laragon/www/parkir_web/composer.json)); terverifikasi pada **PHP 8.4.13**.
- **Laravel Framework**: `^13.17` + `laravel/socialite: ^5.31`.
- **Ekstensi PHP Wajib**: `bcmath`, `ctype`, `curl`, `dom`, `exif`, `fileinfo`, `gd` atau `imagick`, `intl`, `json`, `mbstring`, `openssl`, `pcre`, `pdo`, `pdo_mysql`, `session`, `tokenizer`, `xml`, `zip`, `zlib` (+ `pdo_sqlite`/`sqlite3` bila menjalankan PHPUnit `:memory:`).
- **Node.js & Vite**: Node.js `v20+` LTS (terverifikasi lokal pada `v24.13.0`) untuk build aset Website (`vite`) & Desktop (`vite` + `tsc`).
- **Composer**: `2.x` (terverifikasi lokal pada `2.8.12`).
- **Database Utama**: MySQL `8.0+` atau MariaDB `10.6+` (engine InnoDB untuk transaksi & `lockForUpdate()`).
- **Queue & Scheduler**: Cron per-menit (`php artisan schedule:run`) + Supervisor daemon (`queue:work`).
- **Redis**: Opsional (template `.env.production.example` mendukung `database` sebagai default ringan, dan dapat diupgrade ke `phpredis` saat beban tinggi).
- **WebSocket (`laravel/reverb`)**: Opsional belum aktif; aplikasi saat ini memakai HTTP polling (`15s`).

## 2. Spesifikasi Server Minimum vs Rekomendasi
| Komponen | Minimum Staging / Pilot (1–3 Lokasi) | Rekomendasi Production (Multi-Vendor) |
|---|---|---|
| **Compute** | 2 vCPU, 2 GB RAM, 40 GB SSD NVMe | 4 vCPU, 8 GB RAM, 100 GB SSD NVMe |
| **OS & Web** | Ubuntu 24.04 LTS + Nginx + PHP 8.4-FPM | Ubuntu 24.04 LTS + Nginx + PHP 8.4-FPM |
| **Database** | MySQL 8 / MariaDB 10.6 (localhost/private) | Managed MySQL / VPS DB Private Network |
| **Proses** | Supervisor (2 worker) + Cron | Supervisor + Redis + Offsite Object Backup |

## 3. Kompatibilitas VPS vs Shared Hosting (mis. Hostinger Shared)
- **VPS / Cloud VM**: Mendukung penuh Nginx document root `/public`, PHP-FPM tuning, Supervisor daemon `queue:work`, cron `schedule:run`, SSL Certbot, enkripsi backup `openssl`, dan WebSocket Reverb jika dibutuhkan. **Direkomendasikan sebagai target utama.**
- **Shared Hosting**: Memiliki keterbatasan serius — umumnya **tidak mengizinkan Supervisor/daemon persisten**, membatasi memory/execution time PHP, sering mewajibkan document root tetap `public_html`, serta tidak mendukung server WebSocket terpisah. Bila sementara memakai shared hosting untuk portal awal:
  - Gunakan fallback cron `queue:work --stop-when-empty` per menit ([deploy/cron/nusapark-cron](file:///c:/laragon/www/parkir_web/deploy/cron/nusapark-cron)).
  - Jalankan `npm run build` di CI/komputer build dan upload `public/build/` + `vendor/`.
  - Segera migrasi ke VPS sebelum operasional multi-gerbang ESP32 aktif.

# NusaPark Production Monitoring, Alerting & Log Hygiene

## 1. Metrik yang Wajib Dipantau
| Layer | Sumber Data / Endpoint | Alert Kondisi Kritis |
|---|---|---|
| **Server & Resource** | CPU, RAM, Disk Usage (`df -h`), PHP-FPM process status, MySQL slow queries | Disk > 80%, RAM > 85%, PHP-FPM/MySQL down |
| **Aplikasi & API** | `GET /up` (HTTP 200), `GET /api/v1/control-center/network` (`db_latency_ms`), `GET /api/v1/control-center/api-monitor` | `/up` non-200 > 1 menit, API latency spike, HTTP 5xx naik |
| **Queue & Scheduler** | Supervisor `supervisorctl status nusapark-worker:*`, tabel `failed_jobs`, cron log | Worker mati atau `failed_jobs` bertambah |
| **IoT, Gate & ANPR** | Scheduler `iot:check-offline`, tabel `system_events` (`DEVICE_OFFLINE`, `GATE_ERROR`, `ANPR_FAILED`), Portal `/admin/alerts` & `/vendor/notifications` | ESP32 offline > threshold (`90s`/`120s`), actuator SG90 gagal, lonjakan `pending_review` ANPR |
| **Payment & Webhook** | Tabel `payment_webhook_logs` (`processing_status = rejected`) & `SystemEvent(PAYMENT_FAILED)` | Signature webhook gagal berulang (potensi forgery/secret mismatch) |

## 2. Readiness Audit Berkala
Jalankan kapan saja pada host aplikasi untuk memeriksa kesehatan konfigurasi secara non-destruktif (tanpa mencetak secret):
```bash
php artisan nusapark:readiness-check --strict
```

## 3. Kebersihan Log (Anti Secret Leakage)
- `LOG_CHANNEL=daily` dengan `LOG_DAILY_DAYS=30` dan `LOG_LEVEL=warning` di production ([.env.production.example](file:///c:/laragon/www/parkir_web/.env.production.example)).
- `APP_DEBUG=false` mencegah stack trace dan env dump tampil ke pengguna.
- `IoTCommunicationService::sanitizePayload()` dan `NotificationEngineService::sanitizeMetadata()` menyunting (`[REDACTED]`) seluruh kunci mengandung `secret`, `token`, `password`, `authorization`, `api_key`, `plaintext`, `credential`, dan `qr_token` sebelum persisten ke log/event.
- File log berada di `storage/logs/` yang diblokir akses publiknya oleh aturan Nginx [nusapark.conf](file:///c:/laragon/www/parkir_web/deploy/nginx/nusapark.conf).

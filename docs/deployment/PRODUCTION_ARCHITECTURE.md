# NusaPark Production & Cloud Infrastructure Architecture (Phase 14)

## 1. Gambaran Umum Topologi

```text
                       ┌────────────────────────────┐
                       │   Cloudflare / DNS + TLS   │
                       └─────────────┬──────────────┘
                                     │ HTTPS (443)
                       ┌─────────────▼──────────────┐
                       │   Nginx Reverse Proxy &    │
                       │    PHP 8.3/8.4 PHP-FPM     │
                       │ root: /var/www/nusapark/public
                       └─────────────┬──────────────┘
         ┌───────────────────────────┼───────────────────────────┐
         ▼                           ▼                           ▼
┌─────────────────┐        ┌───────────────────┐       ┌───────────────────┐
│ Website Portal  │        │ REST API /api/v1/ │       │ Payment Webhooks  │
│ (Blade/Tailwind)│        │ (Desktop, Mobile, │       │ (HMAC Verified)   │
└─────────────────┘        │  ESP32 Devices)   │       └───────────────────┘
                           └─────────┬─────────┘
                                     │
         ┌───────────────────────────┼───────────────────────────┐
         ▼                           ▼                           ▼
┌─────────────────┐        ┌───────────────────┐       ┌───────────────────┐
│  MySQL 8.0 /    │        │ Supervisor Queue  │       │  Private Storage  │
│  MariaDB 10.6+  │        │ & Cron Scheduler  │       │  (ANPR / Logs /   │
│  (Private Net)  │        │ (Offline, Prune)  │       │  Encrypted Backup)│
└─────────────────┘        └───────────────────┘       └───────────────────┘
```

## 2. Struktur Domain Contoh
- `nusapark.example.com` — Website utama (Driver Portal, Vendor Portal, Super Admin Portal).
- `api.nusapark.example.com` — Endpoint REST API terpusat (`/api/v1/*`) untuk Desktop, Mobile, dan ESP32.
- `storage.nusapark.example.com` — Opsional apabila nanti memisahkan object storage (S3 / Cloudflare R2).
*(Domain di atas adalah placeholder contoh; tidak ada DNS atau domain produksi yang diubah tanpa persetujuan).*

## 3. Arsitektur Jaringan IoT & Segmentasi MikroTik
Setiap lokasi parkir wajib memisahkan segmen jaringan:
1. **VLAN IoT (`VLAN 20`)**: Khusus ESP32-S3 CAM, scanner QR, dan controller gerbang.
   - Hanya diizinkan outbound HTTPS (`443`) ke server backend (`api.nusapark.*`) + NTP (`123/udp`) + DNS terpercaya.
   - **Dilarang membuka port masuk publik** ke ESP32 dari internet.
2. **VLAN Administrasi / Teknisi (`VLAN 10`)**: Khusus operator gerbang & akses router/VPN WireGuard.
   - Akses panel manajemen router (Winbox/WebFig/API MikroTik) wajib dibatasi ke VLAN Manajemen / VPN, tidak pernah dibuka ke internet publik (`0.0.0.0/0`).
3. **VLAN Tamu / Pengguna (`VLAN 30`)**: Terisolasi penuh (`drop forward` ke VLAN 10 & VLAN 20).

## 4. Strategi Lingkungan Terpisah
1. **Development**: Lokal (`APP_ENV=local`), `.env` terpisah, DB lokal/SQLite testing.
2. **Staging**: Replika konfigurasi production (`APP_ENV=staging`), domain terpisah, menguji migration + backup restore sebelum rilis.
3. **Production**: `APP_ENV=production`, `APP_DEBUG=false`, migrasi terkunci guard (`RUN_MIGRATIONS=true BACKUP_CONFIRMED=true`), rollback siap pakai.

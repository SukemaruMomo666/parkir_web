# NUSAPARK — REST API V1 ARCHITECTURE

> **Kontrak REST API Terpusat untuk Website (AJAX), Desktop Application (Local Gateway & MikroTik), Flutter Mobile Application, Perangkat IoT, dan Sistem Parkir Eksternal.**

---

## 1. Strategi Versioning & Kompatibilitas Mundur

1. **Base Prefix**: Seluruh endpoint baru dan hasil migrasi berada di bawah `/api/v1/...` pada `routes/api.php` (stateless, JSON-only).
2. **Kompatibilitas Endpoint Eksisting**:
   - Endpoint yang sudah diuji oleh Postman/Test suite (`POST /api/login`, `GET /api/user`, `POST /api/logout`, dan `/api/v1/vehicles*`) **dipertahankan** kontrak responsnya sambil menambah alias/versi terstandar di `/api/v1/auth/*`.
3. **Migrasi 37 Route `/api/*` di `routes/web.php`**:
   - Saat ini ada 37 route `/api/notifications/*`, `/api/vendor/*`, dan `/api/admin/*` yang terjebak di `routes/web.php` (memakai session/CSRF).
   - Pada arsitektur target, seluruh endpoint JSON dipindahkan ke `routes/api.php` di bawah `/api/v1/driver/*`, `/api/v1/vendor/*`, dan `/api/v1/admin/*` dengan dukungan autentikasi dual-guard (`auth:sanctum` agar Website SPA/AJAX maupun Flutter/Desktop memakai endpoint yang sama). Route web lama dipertahankan sementara sebagai thin proxy/deprecation wrapper hingga seluruh Blade JS beralih.

---

## 2. Standar Envelope, Header & Konvensi

### Request Headers Standar
- `Accept: application/json`
- `Content-Type: application/json`
- `Authorization: Bearer <sanctum_token>` (atau `X-Device-Signature` / `X-Gateway-Token` untuk IoT & Gateway)
- `X-Client-Platform: web | desktop | flutter | iot | external`
- `X-Request-Id: <uuid-v4>` (opsional dari klien; di-generate otomatis oleh server bila kosong)
- `Idempotency-Key: <uuid-v4>` (wajib untuk `POST` pembayaran, pembukaan gate, dan sinkronisasi offline)

### Response Envelope Standar
```json
{
  "status": "success",
  "message": "Daftar lokasi berhasil diambil",
  "data": [],
  "meta": {
    "current_page": 1,
    "per_page": 15,
    "total": 42,
    "last_page": 3,
    "request_id": "9d8a1e44-5b9a-4f12-9b1c-10c92a4f1234"
  }
}
```
Error validation (`422`) atau otorisasi (`401`/`403`) tetap mengikuti pola yang sudah ada pada `VehicleApiController` dan `StoreVehicleRequest`:
```json
{
  "status": "error",
  "message": "Data tidak valid",
  "errors": {
    "plate_number": ["Nomor pelat kendaraan wajib diisi."]
  },
  "meta": {
    "request_id": "9d8a1e44-5b9a-4f12-9b1c-10c92a4f1234"
  }
}
```

---

## 3. Katalog Endpoint REST API V1

### A. Authentication & Identity (`/api/v1/auth/*`)
| Method | Endpoint | Pengguna | Keterangan |
|---|---|---|---|
| `POST` | `/api/v1/auth/login` | Semua | Login email/phone + password, mengembalikan Sanctum token scoped + `abilities` + `user` + `vendor`. |
| `POST` | `/api/v1/auth/register` | Driver | Registrasi akun driver baru dari mobile/web. |
| `POST` | `/api/v1/auth/oauth/google` | Flutter/Web | Verifikasi Google ID Token untuk login/register mobile terpusat. |
| `POST` | `/api/v1/auth/refresh` | Semua | Rotasi token aktif sebelum kedaluwarsa. |
| `POST` | `/api/v1/auth/logout` | Terautentikasi | Revoke current access token (atau `logout-all` untuk semua device). |
| `GET` | `/api/v1/auth/me` | Terautentikasi | Profil user, role, permissions efektif, dan daftar `vendor` yang terikat. |

*(Endpoint lama `POST /api/login`, `GET /api/user`, `POST /api/logout` tetap diarahkan ke controller yang kompatibel).*

---

### B. Public & Driver Portal / Mobile (`/api/v1/locations/*`, `/api/v1/driver/*`)
*Driver dapat mengakses lokasi lintas vendor tanpa melihat data internal vendor.*

| Method | Endpoint | Keterangan |
|---|---|---|
| `GET` | `/api/v1/locations` | Daftar & pencarian lokasi parkir aktif lintas vendor (filter kota, fasilitas EV/ANPR, koordinat `lat,lng,radius` untuk OpenStreetMap). |
| `GET` | `/api/v1/locations/{code}` | Detail publik lokasi, tarif, jam operasional, dan ringkasan ketersediaan slot. |
| `GET` | `/api/v1/locations/{code}/slots` | Peta status slot publik per lantai/area (`available`, `occupied`, `reserved`). |
| `GET/POST/PUT/PATCH/DELETE` | `/api/v1/vehicles*` | **Sudah ada** (`VehicleApiController`): CRUD kendaraan driver + `setDefault`. |
| `GET/POST` | `/api/v1/driver/reservations` | Daftar & buat reservasi slot parkir. |
| `POST` | `/api/v1/driver/reservations/{code}/cancel` | Pembatalan reservasi sesuai kebijakan refund. |
| `GET` | `/api/v1/driver/sessions/active` | Sesi parkir aktif milik driver (termasuk durasi & estimasi biaya live). |
| `GET` | `/api/v1/driver/history` | Riwayat sesi & reservasi + download struk JSON/PDF (`/receipt`). |
| `POST` | `/api/v1/driver/payments/intents` | Buat intent pembayaran (QRIS / E-Wallet / NFC). |
| `GET` | `/api/v1/driver/payments/{trxRef}/status` | Cek status pembayaran real-time. |
| `GET/PATCH/DELETE` | `/api/v1/driver/notifications*` | Inbox notifikasi driver, unread count, mark read/all. |
| `GET/PUT` | `/api/v1/driver/profile` | Update profil, password, dan preferensi notifikasi. |

---

### C. Vendor Portal & Staff Operations (`/api/v1/vendor/*`)
*Wajib terautentikasi dengan role vendor + `ResolveTenantContext` (`vendor_id` otomatis terikat).*

| Modul | Endpoints Utama |
|---|---|
| **Overview** | `GET /api/v1/vendor/dashboard` (KPI okupansi, sesi aktif, revenue harian, device online) |
| **Locations & Areas** | `apiResource` `/api/v1/vendor/locations`, `/api/v1/vendor/parking-areas`, `/api/v1/vendor/tariffs` |
| **Slots & Live Map** | `apiResource` `/api/v1/vendor/parking-slots`, `GET /api/v1/vendor/locations/{id}/map` |
| **Gates & Control** | `apiResource` `/api/v1/vendor/gates`, `POST /api/v1/vendor/gates/{id}/commands` (open/close/lock), `GET /api/v1/vendor/gates/{id}/logs` |
| **ANPR & IoT** | `GET /api/v1/vendor/anpr/events`, `POST /api/v1/vendor/anpr/events/{id}/review`, `apiResource /api/v1/vendor/iot-devices`, `POST /api/v1/vendor/iot-devices/{id}/ping` |
| **Sessions & Finance** | `GET /api/v1/vendor/sessions`, `POST /api/v1/vendor/sessions/{id}/flag`, `POST .../resolve`, `GET /api/v1/vendor/transactions`, `POST .../reconcile`, `GET /api/v1/vendor/revenue`, `GET /api/v1/vendor/reports/export` |
| **Staff & Admin** | `apiResource /api/v1/vendor/staff`, `GET /api/v1/vendor/subscription`, `GET/POST /api/v1/vendor/billing/invoices*`, `GET/PUT /api/v1/vendor/settings` |

---

### D. Flutter Mobile Monitoring & Field Control (`/api/v1/ops/*`)
*Ditujukan untuk aplikasi Flutter (Admin, Vendor Operations, Field Technician) dengan ability Sanctum `ops:monitor` dan `gate:control`.*

| Method | Endpoint | Keterangan |
|---|---|---|
| `GET` | `/api/v1/ops/overview` | Ringkasan lokasi binaan, gate online/offline, dan alert aktif. |
| `GET` | `/api/v1/ops/devices` | Daftar ESP32-S3 CAM, Servo SG90, LCD ST7789, dan Magnetic Sensor beserta status heartbeat & suhu/RSSI. |
| `GET` | `/api/v1/ops/gates/{gateCode}/telemetry` | Status live palang (`open/closed/fault`), status magnetic sensor (`car_present/clear`), dan deteksi ANPR terakhir. |
| `GET` | `/api/v1/ops/anpr-feed` | Feed hasil deteksi kendaraan & snapshot gambar terbaru (dengan filter lokasi/confidence). |
| `POST` | `/api/v1/ops/gates/{gateCode}/open` | Kontrol buka palang berotorisasi (wajib `reason`, `Idempotency-Key`, permission `gate.command.open`, tercatat di `gate_commands` & `audit_logs`). |
| `POST` | `/api/v1/ops/gates/{gateCode}/close` | Kontrol tutup palang (hanya diizinkan jika `magnetic_sensor` menyatakan area aman / `override_confirm = true`). |
| `POST` | `/api/v1/ops/devices/push-token` | Registrasi FCM/APNs token untuk notifikasi perangkat offline & anomaly alert. |

---

### E. Desktop Application — Local Gateway & MikroTik (`/api/v1/gateway/*`)
*Menggunakan credential khusus Local Gateway (`gateway_uid` + token/HMAC) atau Admin/Teknisi token.*

| Method | Endpoint | Keterangan |
|---|---|---|
| `POST` | `/api/v1/gateway/register` | Registrasi node Desktop Local Gateway ke lokasi vendor. |
| `POST` | `/api/v1/gateway/heartbeat` | Lapor status host, uptime, versi aplikasi, jumlah antrian offline, dan status koneksi MikroTik. |
| `GET` | `/api/v1/gateway/bootstrap` | Tarik konfigurasi lokasi, tarif, daftar gate, perangkat IoT, dan whitelist kendaraan bulanan untuk cache SQLite lokal. |
| `POST` | `/api/v1/gateway/sync` | Unggah batch transaksi/sesi/log yang terjadi saat mode offline (*idempotent* per event UUID). |
| `GET/PUT` | `/api/v1/gateway/mikrotik/routers` | Sinkronisasi inventaris router MikroTik, status interface/WireGuard/VLAN IoT, dan backup konfigurasi. |
| `POST` | `/api/v1/gateway/logs` | Pengiriman log sistem lokal dan API monitoring telemetry dari Desktop App ke pusat. |
| `POST` | `/api/v1/gateway/external-events` | Meneruskan event dari sistem parkir eksternal (POS/Dispenser lama) yang ditangkap di LAN lokasi. |

---

### F. IoT Edge Ingestion & Webhooks (`/api/v1/iot/*`, `/api/v1/webhooks/*`)
*Fallback/companion REST untuk MQTT Broker (khusus upload gambar snapshot besar, verifikasi QR, dan OTA check).*

| Method | Endpoint | Keterangan |
|---|---|---|
| `POST` | `/api/v1/iot/heartbeat` | Heartbeat ESP32-S3 (uptime, heap, RSSI, status Servo/LCD/Magnetic Sensor). |
| `POST` | `/api/v1/iot/detections` | Upload snapshot gambar OV5640 (`multipart/form-data`) + hasil ANPR/OCR + metadata gate. |
| `POST` | `/api/v1/iot/exit/verify-qr` | Validasi tiket QR/barcode saat keluar -> kembalikan tarif & payload QRIS untuk ditampilkan di **LCD ST7789** atau status `paid_open_gate`. |
| `POST` | `/api/v1/iot/magnetic-events` | Konfirmasi kendaraan telah melewati palang (`vehicle_cleared`) untuk menutup Servo SG90 & menyelesaikan fase entry/exit. |
| `POST` | `/api/v1/iot/commands/{commandUuid}/ack` | Konfirmasi eksekusi perintah buka/tutup palang oleh perangkat. |
| `POST` | `/api/v1/webhooks/payments/{provider}` | Callback resmi payment gateway (verifikasi signature HMAC provider). |
| `POST` | `/api/v1/external/v1/events` | Webhook integrasi langsung dari sistem parkir eksternal berbasis API Client credentials. |

---

### G. Global Super Admin (`/api/v1/admin/*`)
*Hanya untuk `Super Admin` dengan audit logging wajib.*

- `/api/v1/admin/dashboard/metrics`, `/api/v1/admin/health`
- `/api/v1/admin/tenants*`, `/api/v1/admin/locations*`, `/api/v1/admin/users*`
- `/api/v1/admin/iot-devices*`, `/api/v1/admin/transactions*`, `/api/v1/admin/revenue*`
- `/api/v1/admin/subscriptions*`, `/api/v1/admin/billing*`
- `/api/v1/admin/alerts*`, `/api/v1/admin/incidents*`
- `/api/v1/admin/api-clients*`, `/api/v1/admin/audit-logs*`, `/api/v1/admin/roles*`, `/api/v1/admin/platform-settings*`

---

## 4. Rate Limiting & CORS Policy

| Tier Endpoint | Limit Rekomendasi | Key Limiter |
|---|---|---|
| `/api/v1/auth/login` & `/register` | 5 req / menit | `email/phone + IP` |
| `/api/v1/driver/*` & `/api/v1/vehicles*` | 60 req / menit | `user_id` |
| `/api/v1/vendor/*` & `/api/v1/ops/*` | 120 req / menit | `user_id + vendor_id` |
| `/api/v1/ops/gates/*/open|close` | 10 req / menit per gate | `user_id + gate_id` |
| `/api/v1/iot/*` & `/api/v1/gateway/*` | 300 req / menit | `device_uid / gateway_uid` |
| `/api/v1/external/*` | Sesuai `api_clients.rate_limit_per_min` | `client_id` |

- **CORS (`config/cors.php`)**: Izinkan origin Web portal dan header `Authorization`, `Content-Type`, `X-Request-Id`, `Idempotency-Key` tanpa wildcard `*` pada kredensial cookie. Flutter & Desktop menggunakan Bearer Token sehingga bebas dari isu cookie cross-origin.

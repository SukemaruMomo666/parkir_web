# NusaPark Unified API Contracts (Phase 13)

## 1. Standar Envelope, Status Code & Format Data

Seluruh endpoint REST `/api/v1/*` (`routes/api.php`) mematuhi format JSON berikut:

- **Success Envelope**:
  ```json
  {
    "status": "success",
    "message": "Opsional pesan deskriptif",
    "data": {},
    "meta": {
      "current_page": 1,
      "last_page": 1,
      "per_page": 15,
      "total": 10
    }
  }
  ```
- **Error Envelope**:
  ```json
  {
    "status": "error",
    "error_code": "OPSIONAL_DOMAIN_CODE",
    "message": "Pesan error yang jelas",
    "errors": {}
  }
  ```
- **HTTP Status Codes**:
  - `200 OK`, `201 Created`, `202 Accepted` (ANPR / Check-in menunggu review manual)
  - `400 Bad Request` (mis. kredensial dikirim di query string)
  - `401 Unauthorized` (token hilang, tidak valid, kedaluwarsa, atau HMAC webhook invalid)
  - `402 Payment Required` (`scan-ticket` saat biaya parkir belum dibayar)
  - `403 Forbidden` (pelanggaran RBAC, isolasi tenant lintas vendor, IDOR, akun nonaktif/suspended)
  - `404 Not Found`
  - `409 Conflict` (`DOUBLE_PAYMENT_BLOCKED`, `COMMAND_EXPIRED`, `COMMAND_ALREADY_EXECUTED`, `COMMAND_TERMINAL_STATE`, `VEHICLE_PRESENT_SAFETY_INTERLOCK`)
  - `422 Unprocessable Entity` (validasi payload)
  - `429 Too Many Requests` (rate limiter login, forgot-password, IoT, webhook)
- **Format Tanggal**: ISO-8601 (`Carbon::toIso8601String()`). Khusus sinkronisasi ESP32 tanpa NTP, `GateCommandResource` & `/iot/devices/commands` menyertakan Unix epoch integer (`expires_at_epoch`, `meta.server_epoch`).
- **Format Nominal**: Integer IDR tanpa desimal (mis. `5000` untuk Rp 5.000).

---

## 2. Peta Kontrak per Aplikasi Klien

### A. Autentikasi Terpusat (Website AJAX, Desktop Tauri 2, Mobile Flutter)
| Method & Path | Autentikasi | Dipakai Oleh | Status |
|---|---|---|---|
| `POST /api/v1/auth/login` | Public (`throttle`) | Desktop, Mobile, External | Tersedia (`web`, `desktop`, `flutter`) |
| `POST /api/v1/auth/forgot-password` | Public (`throttle`) | Mobile (`auth_service.dart`) | Tersedia |
| `GET /api/v1/auth/me` | `auth.api` Bearer | Desktop, Mobile | Tersedia |
| `POST /api/v1/auth/logout` | `auth.api` Bearer | Desktop, Mobile | Tersedia |
| `POST /api/v1/auth/logout-all` | `auth.api` Bearer | API / Security | Tersedia |
| `POST /api/v1/auth/refresh` | `auth.api` Bearer | API | Tersedia |
| `GET /api/v1/auth/tokens`, `DELETE /api/v1/auth/tokens/{id}` | `auth.api` Bearer | API | Tersedia |
| `POST /api/v1/auth/google/mobile` | Public (ID Token) | Mobile Google Sign-In | **Belum Tersedia** (Web OAuth `/auth/google/redirect` berbasis session browser) |

### B. Control Center & Monitoring (Desktop Tauri 2 & Mobile Admin/Teknisi)
| Method & Path | Middleware | Keterangan Kontrak |
|---|---|---|
| `GET /api/v1/control-center/overview` | `auth.api`, `tenant`, `permission` | KPI lokasi, gerbang, perangkat, sesi aktif, transaksi hari ini (`meta.refresh_mode: polling`). |
| `GET /api/v1/control-center/gates` | `auth.api`, `tenant`, `permission` | Daftar gerbang + komponen (`esp32_status`, `servo_status`, `camera_status`, `sensor_status`), perintah terakhir, riwayat sesi. |
| `POST /api/v1/gates/{id}/commands` | `auth.api`, `tenant`, `permission:open_gate` | Body: `{command, reason, safety_acknowledged}`. Response `201` dengan `data` = `GateCommandResource` flat (`id`, `command_uuid`, `command_type`, `status`, `expires_at`, `expires_at_epoch`). |
| `GET /api/v1/iot/devices` & `/iot/devices/{id}` | `auth.api`, `tenant`, `permission` | Daftar & detail perangkat IoT ter-scope vendor (atau global untuk platform admin). |
| `GET /api/v1/control-center/devices/{id}/commands` | `auth.api`, `tenant`, `permission` | Paginasi riwayat perintah gate untuk device terkait. |
| `GET /api/v1/control-center/network` | `auth.api`, `tenant`, `permission` | Status API, latensi DB, daftar node perangkat, gangguan 24 jam, dan status `mikrotik_routeros` (`not_configured`). |
| `GET/POST/PATCH /api/v1/control-center/integrations*` | `auth.api`, `tenant`, `permission` | Konfigurasi & log integrasi sistem parkir lama (kredensial di-hash, tidak pernah diekspos plaintext). |
| `GET /api/v1/control-center/api-monitor` | `auth.api`, `tenant`, `permission` | Monitor aktivitas log IoT (`device_logs`) & integrasi (`integration_logs`). |
| `GET/POST /api/v1/control-center/remote-support/devices/{id}*` | `auth.api`, `tenant`, `permission` | Diagnostik error/telemetri & catatan teknisi teraudit (`remote_shell_enabled: false`). |

### C. Driver, Sesi Parkir, ANPR, Reservasi, Pembayaran & Notifikasi
- **Vehicles**: `GET/POST /api/v1/vehicles`, `GET/PUT/PATCH/DELETE /api/v1/vehicles/{id}`, `PATCH /api/v1/vehicles/{id}/default` (payload `POST` memakai field `type` bukan `vehicle_type`).
- **Parking Sessions & Tickets**: `GET /api/v1/parking-sessions/active`, `GET /api/v1/driver/sessions`, `GET /api/v1/parking-sessions/{id}`, `GET /api/v1/parking-sessions/{id}/estimate` (`estimated_fee`), `POST /api/v1/parking-sessions/{id}/calculate` (`total_fee`), `POST /api/v1/parking-sessions/{id}/exit`, `GET /api/v1/tickets/{token}/validate`.
- **ANPR**: `GET /api/v1/anpr/recognitions`, `GET /api/v1/anpr/recognitions/{id}`, `GET /api/v1/anpr/recognitions/{id}/image`, `POST /api/v1/anpr/recognitions/{id}/review`, `GET /api/v1/anpr/vehicles/{plate}`.
- **Reservations & Discovery**: `GET /api/v1/parking/locations`, `GET /api/v1/parking/locations/{id}/availability`, `GET /api/v1/parking/locations/{id}/rates`, `GET/POST /api/v1/reservations`, `POST /api/v1/reservations/{id}/cancel`, `POST /api/v1/reservations/{id}/check-in`, `GET /api/v1/reservations/{id}/ticket`.
- **Payments & Webhook**: `GET /api/v1/payments`, `POST /api/v1/payments`, `GET /api/v1/payments/{id}`, `POST /api/v1/webhooks/payments/{provider}` (`X-Webhook-Signature` HMAC).
- **Notifications & Events**: `GET /api/v1/notifications`, `GET /api/v1/notifications/unread-count`, `PATCH /api/v1/notifications/{id}/read`, `POST /api/v1/notifications/read-all`, `GET/PUT /api/v1/notifications/preferences`, `GET /api/v1/events`.
- **Gap Notifikasi Push Mobile**: Endpoint registrasi FCM device token `POST /api/v1/notifications/devices` **belum tersedia**.

### D. ESP32 IoT Firmware (`auth.device` via Header `X-Device-Id` & `X-Device-Secret`)
- `POST /api/v1/iot/devices/heartbeat`, `POST /api/v1/iot/devices/telemetry`, `POST /api/v1/iot/devices/logs`, `GET /api/v1/iot/devices/config`
- `GET /api/v1/iot/devices/commands` (mengembalikan `data[*].expires_at_epoch` dan `meta.server_epoch`), `POST /api/v1/iot/devices/commands/{id}/acknowledge`, `POST /api/v1/iot/devices/commands/{id}/result`
- `POST /api/v1/iot/gates/vehicle-detected`, `POST /api/v1/iot/gates/anpr-result`, `POST /api/v1/iot/gates/scan-ticket`, `POST /api/v1/iot/gates/scan-reservation`, `POST /api/v1/iot/gates/sensor-events`, `GET /api/v1/iot/gates/{id}/status`
- `POST /api/v1/iot/anpr/captures` (upload multipart gambar OV5640)

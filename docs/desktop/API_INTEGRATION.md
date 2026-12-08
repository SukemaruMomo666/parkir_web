# Integrasi Laravel REST API V1 — NusaPark Control Center (Phase 11)

Seluruh komunikasi data Control Center dipisahkan dari komponen React melalui `desktop/src/services/`:

## Endpoint Laravel yang Digunakan
| Service Desktop | Method & Endpoint Laravel | Fungsi |
| :--- | :--- | :--- |
| `AuthService` | `POST /api/v1/auth/login`, `GET /api/v1/auth/me`, `POST /api/v1/auth/logout` | Autentikasi akun terdaftar, role & permission backend, pencabutan token |
| `DashboardService` | `GET /api/v1/control-center/overview` | 12 KPI operasional real-time & aktivitas sistem terbaru |
| `DeviceService` | `GET /api/v1/iot/devices`, `GET /api/v1/iot/devices/{id}`, `GET /api/v1/control-center/devices/{id}/commands` | Monitoring, filter status/jenis/vendor/lokasi, telemetry, heartbeat, perintah |
| `GateService` | `GET /api/v1/control-center/gates`, `POST /api/v1/gates/{id}/commands` | Status gerbang, servo, ESP32, kamera, sensor, serta perintah manual teraudit |
| `AnprService` | `GET /api/v1/anpr/recognitions`, `GET /api/v1/anpr/recognitions/{id}/image`, `POST /api/v1/anpr/recognitions/{id}/review`, `GET /api/v1/anpr/vehicles/{plate}` | Capture terbaru, verifikasi plat, koreksi OCR, riwayat kendaraan |
| `NetworkService` | `GET /api/v1/control-center/network` | Status server/API, latency DB/API, IP perangkat edge, riwayat gangguan, adapter MikroTik |
| `IntegrationService` | `GET/POST /api/v1/control-center/integrations`, `PATCH /api/v1/control-center/integrations/{id}`, `GET /api/v1/control-center/integrations/{id}/logs` | Adapter sistem parkir lama vendor & log sinkronisasi |
| `EventService` | `GET /api/v1/events`, `GET /api/v1/control-center/api-monitor`, `GET/POST /api/v1/control-center/remote-support/devices/{id}*` | Audit event log, API monitor tersanitasi, diagnosa & catatan teknisi |

## Endpoint / Kemampuan Opsional Untuk Pengembangan Lanjutan
1. **Live Video / WebRTC RTSP Stream ANPR (`GET /api/v1/anpr/streams/{gate_id}`)**: Belum tersedia di backend; Control Center menampilkan capture API resmi tanpa live feed palsu.
2. **MikroTik RouterOS Live Telemetry Adapter (`POST /api/v1/control-center/network/mikrotik/test`)**: Belum diaktifkan; UI menampilkan adapter `mikrotik_routeros` dengan status `Not Configured`.
3. **WebSocket Real-Time Push (`laravel/reverb` channel desktop)**: Backend saat ini aktif menggunakan HTTP Polling 15 detik (`refresh_mode: 'polling'`).
4. **Full Raw HTTP Request Log Table**: Endpoint `/api/v1/control-center/api-monitor` saat ini menggabungkan `device_logs` & `integration_logs` backend bersama buffer telemetry lokal klien (tersanitasi). Jika diperlukan riwayat HTTP penuh per endpoint web/API, tambahkan middleware sampling log khusus non-sensitif di Laravel.

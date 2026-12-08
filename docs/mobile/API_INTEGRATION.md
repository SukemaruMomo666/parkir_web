# Integrasi Laravel REST API V1 — NusaPark Mobile (Phase 12)

Seluruh komunikasi REST dikelola oleh [`ApiClient`](file:///c:/laragon/www/parkir_web/mobile/lib/core/network/api_client.dart) dan 11 service terpisah di `mobile/lib/shared/services/`.

## Endpoint Laravel yang Terhubung
| Service Flutter | Endpoint Laravel V1 | Keterangan |
| :--- | :--- | :--- |
| `AuthService` | `POST /api/v1/auth/login`, `GET /api/v1/auth/me`, `POST /api/v1/auth/logout`, `POST /api/v1/auth/forgot-password` | Login Bearer, profil/role/permission, logout revoke token, lupa password |
| `DashboardService` | `GET /api/v1/control-center/overview` | Metrik operasional Admin & Teknisi |
| `DeviceService` | `GET /api/v1/iot/devices`, `GET /api/v1/iot/devices/{id}`, `GET /api/v1/control-center/devices/{id}/commands` | Monitoring, filter status, telemetry, log & riwayat perintah |
| `GateService` | `GET /api/v1/control-center/gates`, `POST /api/v1/gates/{id}/commands` | Status gerbang/ESP32/servo/kamera/sensor & perintah manual teraudit |
| `AnprService` | `GET /api/v1/anpr/recognitions`, `POST /api/v1/anpr/recognitions/{id}/review` | Pengenalan plat, konfirmasi & koreksi |
| `VehicleService` | `GET/POST /api/v1/vehicles`, `PUT /api/v1/vehicles/{id}`, `PATCH /api/v1/vehicles/{id}/default`, `DELETE /api/v1/vehicles/{id}` | Manajemen kendaraan Driver |
| `ParkingService` | `GET /api/v1/parking-sessions/active`, `GET /api/v1/driver/sessions`, `GET /api/v1/parking-sessions/{id}/estimate` | Sesi aktif, riwayat & estimasi tarif dari backend |
| `ReservationService` | `GET /api/v1/parking/locations*`, `GET/POST /api/v1/reservations*`, `POST /api/v1/reservations/{id}/cancel` | Pencarian peta, ketersediaan, reservasi & token QR |
| `PaymentService` | `GET/POST /api/v1/payments` | Daftar tagihan & status settlement webhook dari server |
| `NotificationService` | `GET /api/v1/notifications`, `GET /api/v1/notifications/unread-count`, `PATCH /api/v1/notifications/{id}/read`, `POST /api/v1/notifications/read-all` | Notifikasi 9 kategori & HTTP polling 15 detik |
| `TechnicianService` | `GET /api/v1/control-center/remote-support/devices/{id}`, `POST /api/v1/control-center/remote-support/devices/{id}/notes` | Diagnosa gangguan & catatan pemeriksaan teknisi |

## Kebutuhan API Tambahan Untuk Pengembangan Berikutnya
1. **Google Mobile OAuth Token Exchange (`POST /api/v1/auth/google/mobile`)**: Untuk memverifikasi Google ID Token dari SDK `google_sign_in` di Flutter.
2. **Registrasi Token Device FCM (`POST /api/v1/notifications/devices`)**: Untuk menyimpan FCM registration token per device setelah project Firebase dikonfigurasi.
3. **WebSocket Real-Time Push (`laravel/reverb`)**: Backend saat ini menggunakan HTTP Polling (`15s`); WebSocket belum aktif di server.

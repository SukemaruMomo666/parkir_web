# NusaPark IoT API Protocol (v1)

Seluruh endpoint berada di bawah prefix `/api/v1` (`routes/api.php`) dan menggunakan rate limiter terpisah: `iot-api` (120 req/menit untuk user manajemen) dan `iot-device` (180 req/menit per perangkat/IP untuk komunikasi hardware).

## 1. Manajemen Perangkat (Human / Admin / Vendor / Desktop / Mobile)

Middleware: `auth.api`, `tenant`, `throttle:iot-api`, serta permission `manage_iot_devices|manage_platform_iot` + `IoTDevicePolicy`.

| Method | Endpoint | Controller Action | Deskripsi |
| --- | --- | --- | --- |
| `POST` | `/api/v1/iot/devices/register` | `IoTDeviceApiController@register` | Registrasi perangkat + issue secret satu kali (`201`) |
| `GET` | `/api/v1/iot/devices` | `IoTDeviceApiController@index` | Daftar perangkat scoped ke vendor (atau semua untuk Super Admin) |
| `GET` | `/api/v1/iot/devices/{id}` | `IoTDeviceApiController@show` | Detail perangkat, metadata kredensial, telemetry & log terbaru |
| `PUT\|PATCH` | `/api/v1/iot/devices/{id}` | `IoTDeviceApiController@update` | Update konfigurasi, IP, firmware, lokasi/gate, status operasional |
| `DELETE` | `/api/v1/iot/devices/{id}` | `IoTDeviceApiController@destroy` | Soft-delete perangkat + revokasi seluruh kredensial aktif |
| `POST` | `/api/v1/iot/devices/{id}/credentials/rotate` | `IoTDeviceApiController@rotateCredential` | Rotasi kredensial dan kembalikan secret baru satu kali |
| `DELETE` | `/api/v1/iot/devices/{id}/credentials/{credentialId}` | `IoTDeviceApiController@revokeCredential` | Revokasi kredensial spesifik |

## 2. Komunikasi Perangkat IoT (ESP32-S3 / Edge Controllers)

Middleware: `auth.device` (`X-Device-Id` + `X-Device-Secret`), `throttle:iot-device`.

| Method | Endpoint | Controller Action | Deskripsi |
| --- | --- | --- | --- |
| `POST` | `/api/v1/iot/devices/heartbeat` | `IoTCommunicationApiController@heartbeat` | Lapor keepalive, uptime, IP, firmware, metrik opsional |
| `POST` | `/api/v1/iot/devices/telemetry` | `IoTCommunicationApiController@telemetry` | Kirim telemetry sensor/hardware (idempoten) |
| `POST` | `/api/v1/iot/devices/logs` | `IoTCommunicationApiController@logs` | Kirim log aktivitas/error append-only (idempoten & sanitasi secret) |
| `GET` | `/api/v1/iot/devices/config` | `IoTCommunicationApiController@config` | Ambil konfigurasi perangkat, interval heartbeat, lokasi & gerbang |
| `GET` | `/api/v1/iot/devices/commands` | `IoTCommunicationApiController@commands` | Polling command tertunda (`queued` -> `sent`), non-expired |
| `POST` | `/api/v1/iot/devices/commands/{id}/acknowledge` | `IoTCommunicationApiController@acknowledgeCommand` | Konfirmasi hasil command (`acknowledged` / `failed`), menolak kedaluwarsa (`409`) & lintas perangkat (`403`) |
| `POST` | `/api/v1/iot/devices/qr-scan` | `IoTCommunicationApiController@qrScan` | Validasi QR tiket di lokasi perangkat (`200` valid, `422` invalid, `403` lintas lokasi/vendor) |

Endpoint kompatibilitas Phase 3 (`POST /api/v1/iot/heartbeat`, `POST /api/v1/iot/events`) pada `DeviceAuthApiController` tetap dipertahankan.

> Catatan Batasan Fase 6: Sistem menyediakan fondasi antrean command dan acknowledgement (`gate_commands`), namun belum mengeksekusi penggerakan palang/servo fisik secara langsung.

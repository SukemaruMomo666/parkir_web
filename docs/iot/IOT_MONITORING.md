# NusaPark IoT Monitoring, Heartbeat & Logging

Dokumen ini menjelaskan perhitungan status koneksi oleh server, logging perangkat, serta integrasi data nyata pada portal Vendor dan Super Admin.

## 1. Perhitungan Online/Offline oleh Server

Server **tidak mempercayai klaim status online dari klien tanpa verifikasi timestamp**.
- Konfigurasi utama di `config/iot.php`:
  - `heartbeat_timeout_seconds`: `120` detik (default).
  - `degraded_latency_threshold_seconds`: `90` detik.
  - `default_heartbeat_interval_seconds`: `30` detik.
- `IoTDevice::computedConnectionStatus()` mengevaluasi:
  1. Jika `operational_status` termasuk status terblokir (`inactive`, `disabled`, `decommissioned`), status koneksi selalu `offline`.
  2. Jika `last_heartbeat_at ?? last_seen_at` kosong, status koneksi adalah `unknown`.
  3. Jika selisih waktu server melebihi `heartbeat_timeout_seconds`, status dihitung sebagai `offline`.
  4. Jika belum timeout namun status tercatat `degraded`, tetap `degraded`; selain itu `online`.
- `IoTDeviceManagementService::syncStaleDevices()` menyinkronkan perangkat yang melewati batas timeout di database menjadi `offline` dan mencatat event `device_disconnected` pada `device_logs`.

## 2. Device Logging (`device_logs`)

Endpoint `POST /api/v1/iot/devices/logs` dan event sistem (koneksi, diskoneksi, kegagalan autentikasi, status operasional, acknowledgement command, QR scan) menulis log append-only dengan:
- Sanitasi otomatis melalui `IoTCommunicationService::sanitizePayload()` untuk menyensor field sensitif (`secret`, `token`, `password`, `authorization`, `api_key`, `plaintext`, `credential`).
- Pembaruan otomatis `iot_devices.last_error_message` saat level log adalah `error` atau `critical`.
- Dukungan `idempotency_key` untuk mencegah duplikasi retry log perangkat.

## 3. Integrasi Dashboard Web Nyata (Vendor & Super Admin)

Seluruh halaman monitoring IoT terhubung langsung ke database tanpa angka dummy:
- `/vendor/iot-devices` (`VendorController::iotDevices`, presenter `IoTWebPresenter::vendorDevice` & `IoTWebPresenter::deviceLog`): inventaris perangkat vendor, metrik kesehatan/konektivitas, filter tipe perangkat (termasuk 8 tipe standar IoT Phase 6), CRUD perangkat, serta 10 log diagnostik terbaru.
- `/vendor/gates` (`VendorController::gates`, presenter `ParkingWebPresenter::vendorGate`): status gerbang yang mencerminkan `computedConnectionStatus()` perangkat terhubung.
- `/vendor/anpr` (`VendorController::anpr`, presenter `IoTWebPresenter::vendorAnprCamera` & `IoTWebPresenter::vendorAnprEvent`): kamera ANPR/ESP32-CAM dari `iot_devices`, jumlah pembacaan hari ini (`today_reads_count`), serta review/koreksi event `gate_events`.
- `/admin/iot` (`AdminController::iot`, presenter `IoTWebPresenter::adminDevice`): monitoring nasional lintas vendor & lokasi, freshness telemetry (`fresh`, `delayed`, `stale`, `unknown`), metrik global, kontrol status operasional, serta ekspor CSV nyata.

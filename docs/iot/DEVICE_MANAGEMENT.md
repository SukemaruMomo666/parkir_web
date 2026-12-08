# NusaPark IoT Device Management Architecture

Dokumen ini menjelaskan manajemen siklus hidup perangkat IoT di NusaPark (Phase 6), yang mengintegrasikan pendaftaran perangkat, keterkaitan vendor/lokasi/gerbang, pemisahan status koneksi vs status operasional, serta isolasi multi-tenant.

## 1. Struktur Database Terkait

Implementasi membangun dan memperluas tabel IoT pada:
- `device_types` — Katalog tipe perangkat IoT (`DeviceTypeSeeder`).
- `iot_devices` — Identitas perangkat, relasi `vendor_id`, `location_id`, `gate_id`, `device_type_id`, `device_code`, `device_name`, `description`, `serial_number`, `connection_status`, `operational_status`, `last_seen_at`, `last_heartbeat_at`, `heartbeat_interval_seconds`, `firmware_version`, `uptime_seconds`, `local_ip`, `mac_address`, `config_json`, `config_version`, `last_error_message`.
- `device_credentials` — Kredensial ter-hash SHA-256 (`identifier`, `secret_hash`, `secret_prefix`, `scopes_json`, `is_active`, `revoked_at`, `rotated_at`, `expires_at`).
- Migration tambahan Phase 6: `database/migrations/2026_12_08_000011_enhance_iot_devices_telemetry_and_logs_tables.php`.

## 2. Jenis Perangkat yang Didukung

Dikonfigurasi secara terpusat di `config/iot.php` dan di-seed ke `device_types`:

| Kode Tipe (`device_type`) | Label | Deskripsi |
| --- | --- | --- |
| `esp32_controller` | ESP32 Controller | Mikrokontroler utama gerbang & sensor |
| `esp32_camera` | ESP32-S3 Camera | ESP32-S3 CAM (OV5640) capture kendaraan/tiket |
| `anpr_camera` | ANPR Camera | Kamera pengenal pelat nomor otomatis |
| `qr_scanner` | QR Scanner | Pemindai QR tiket masuk/keluar |
| `lcd_display` | LCD Display | Panel display tarif/instruksi pada gerbang |
| `magnetic_sensor` | Magnetic Sensor | Sensor loop/magnetik deteksi kehadiran kendaraan |
| `servo_controller` | Servo Controller | Modul kontrol motor servo palang (foundation protokol) |
| `iot_gateway` | IoT Gateway | Gateway/MikroTik lokal untuk jembatan konektivitas |

Tipe legacy Phase 2–4 (`barrier_controller`, `slot_sensor`, `guidance_display`, `payment_kiosk`, `edge_gateway`, `loop_detector`, `safety_beam`, `camera`) tetap didukung untuk kompatibilitas backward.

## 3. Manajemen & Aturan Domain

Layanan utama: `app/Services/IoT/IoTDeviceManagementService.php` dengan otorisasi `app/Policies/IoTDevicePolicy.php`.

- **Validasi Kepemilikan**:
  - `location_id` harus dimiliki oleh vendor aktor (kecuali Super Admin / `manage_platform_iot`).
  - `gate_id` opsional; jika diisi, wajib milik vendor dan lokasi yang sama.
  - Vendor tidak dapat mendaftarkan atau memindahkan perangkat ke lokasi/gerbang milik vendor lain (`403 AuthorizationException` / `422 ValidationException`).
- **Pemisahan Status**:
  - **Operational Status** (`App\Enums\DeviceOperationalStatus`): `active`, `inactive`, `maintenance`, `disabled`, `fault`, `decommissioned`.
  - **Connection Status** (`App\Enums\DeviceConnectionStatus`): `online`, `offline`, `degraded`, `unknown` (dihitung oleh server).
- **Soft Delete & Decommissioning**:
  - Penghapusan perangkat (`deleteDevice()`) merevokasi semua kredensial aktif pada `device_credentials`, mengubah `operational_status` ke `decommissioned` dan `connection_status` ke `offline`, mencatat `AuditLog`, lalu melakukan `softDelete()`.

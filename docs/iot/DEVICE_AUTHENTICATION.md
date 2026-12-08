# NusaPark IoT Device Authentication & Security

Dokumen ini menjelaskan mekanisme autentikasi perangkat IoT berbasis `X-Device-Id` dan `X-Device-Secret` serta kontrol keamanan terkait.

## 1. Penyimpanan Kredensial & One-Time Secret

- Model `App\Models\DeviceCredential` mengelola penerbitan kredensial melalui `DeviceCredential::issueForDevice()`.
- Secret plaintext dibuat dengan prefiks `npd_` dan panjang acak kriptografis, namun **tidak pernah** disimpan di database.
- Kolom `secret_hash` menyimpan hash `SHA-256` dari plaintext, sedangkan `secret_prefix` hanya menyimpan potongan awal identifikasi non-sensitif (`$hidden = ['secret_hash']`).
- Secret plaintext **hanya dikembalikan satu kali** pada:
  - `POST /api/v1/iot/devices/register` (`201 Created`)
  - `POST /api/v1/iot/devices/{id}/credentials/rotate` (`200 OK`)
- Endpoint baca (`GET /api/v1/iot/devices/{id}`) hanya mengembalikan metadata kredensial (`id`, `identifier`, `auth_type`, `secret_prefix`, `is_active`, `last_used_at`, `expires_at`, `revoked_at`).

## 2. Middleware & Header Autentikasi Perangkat

Middleware `auth.device` (`app/Http/Middleware/AuthenticateIoTDevice.php`) memproses setiap request perangkat:
1. Menolak kredensial pada query parameter (`secret`, `device_secret`, `token`, `password`) dengan status `400 Bad Request`.
2. Memvalidasi header `X-Device-Id` (atau `X-Device-Identifier`) dan `X-Device-Secret`.
3. Memverifikasi hash melalui `DeviceAuthService::authenticate()`.
4. Mengikat `iot_device`, `device_credential`, serta `TenantContext` (`vendor_id` milik perangkat) ke request.

## 3. Penolakan Status Operasional & Audit Kegagalan

- Perangkat dengan status `inactive`, `disabled`, atau `decommissioned` ditolak pada proses autentikasi (`DeviceOperationalStatus::isBlockedFromAuth()` -> `401 Unauthorized`).
- Perangkat dalam status `maintenance` tetap diizinkan mengirim heartbeat dan log diagnostik agar teknisi dapat memantau pemeliharaan.
- **Logging Kegagalan Autentikasi**:
  - Setiap kegagalan autentikasi (kredensial tidak dikenal, secret salah, kredensial direvokasi/kedaluwarsa, status perangkat diblokir, atau ketidaksesuaian vendor/lokasi) dicatat ke `audit_logs` (`action: device.auth_failed`) serta `device_logs` (`event_type: auth_failed`, level `warning`) **tanpa** menyertakan secret plaintext.

## 4. Rotasi & Revokasi Kredensial

- `DeviceAuthService::rotateCredential()` menonaktifkan (`is_active = false`, `revoked_at`, `rotated_at`) seluruh kredensial aktif lama dalam transaksi database dan menerbitkan pasangan identifier/secret baru.
- `DeviceAuthService::revokeCredential()` mencabut kredensial spesifik secara langsung sehingga tidak lagi diterima oleh `auth.device`.

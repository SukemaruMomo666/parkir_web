# NUSAPARK — IOT DEVICE AUTHENTICATION ARCHITECTURE

> **Mekanisme Autentikasi Khusus Perangkat Edge (ESP32-S3 CAM OV5640, Servo SG90, LCD ST7789, Magnetic Sensor) Tanpa Akun Manusia.**

---

## 1. Prinsip Dasar Keamanan Perangkat

1. **Pemisahan Identitas Manusia vs Mesin**: Perangkat ESP32 tidak pernah login memakai akun manusia (`users`). Perangkat menggunakan pasangan identitas & kredensial mesin di tabel **`iot_devices`** dan **`device_credentials`**.
2. **Tidak Ada Plaintext di Database**: Secret perangkat (format `npd_<48 hex>`) hanya ditampilkan sekali saat provisioning/rotasi dan disimpan dalam bentuk hash **`SHA-256`** (`device_credentials.secret_hash`), disembunyikan dari serialisasi model (`$hidden`).
3. **Kredensial Dilarang di URL**: Middleware `AuthenticateIoTDevice` (`auth.device`) menolak dengan status **`400 Bad Request`** jika parameter query `secret`, `device_secret`, `token`, atau `password` muncul di URL. Kredensial wajib dikirim melalui HTTP header:
   - `X-Device-Id: <device_credential.identifier>`
   - `X-Device-Secret: <plaintext_secret>`
4. **Pemisahan Status Koneksi vs Operasional**:
   - `connection_status` (`online | offline | degraded | unknown`) diperbarui otomatis saat autentikasi/heartbeat berhasil.
   - `operational_status` (`active | inactive | maintenance | fault | decommissioned`) dikendalikan operator/admin; perangkat `inactive` atau `decommissioned` langsung ditolak (`401`) meski kredensialnya masih cocok.

---

## 2. Siklus Hidup Kredensial Perangkat (`DeviceAuthService`)

```mermaid
sequenceDiagram
    participant Admin as Vendor Owner / Tech Admin
    participant API as Laravel Backend (DeviceAuthService)
    participant DB as MySQL (iot_devices & device_credentials)
    participant ESP as ESP32-S3 CAM OV5640

    Admin->>API: Provision / Rotate Credential (POST .../credentials/rotate)
    API->>DB: Nonaktifkan credential lama, simpan SHA-256 credential baru
    API->>DB: Catat AuditLog (device.credential_rotated, tanpa secret)
    API-->>Admin: Kembalikan identifier + plaintext secret (1x tampil)
    Admin->>ESP: Flash / Provision secret ke NVS terenkripsi ESP32-S3

    ESP->>API: POST /api/v1/iot/heartbeat (Header: X-Device-Id & X-Device-Secret)
    API->>API: AuthenticateIoTDevice -> hash_equals + cek operational_status
    API->>DB: Update last_seen_at, connection_status=online, simpan DeviceTelemetry & DeviceLog
    API-->>ESP: 200 OK
```

1. **Registrasi Kredensial**: `DeviceAuthService::registerCredential($device)` menghasilkan `identifier` unik (`{device_code}-{6-char}`) dan `secret` acak berentropi tinggi, serta mencatat `device.credential_created` di `audit_logs`.
2. **Rotasi Kredensial**: `POST /api/v1/vendor/iot-devices/{id}/credentials/rotate` dalam transaksi DB menonaktifkan kredensial aktif sebelumnya (`is_active = false`, `rotated_at = now()`, `revoked_at = now()`) dan menerbitkan kredensial baru. Kredensial lama langsung gagal (`401`) seketika.
3. **Pencabutan (Revocation)**: `POST /api/v1/vendor/iot-devices/{id}/credentials/{credentialId}/revoke` langsung memblokir perangkat tanpa harus menghapus record historis `iot_devices` atau `device_logs`.

---

## 3. Otorisasi Vendor, Lokasi & Gate

Saat middleware `AuthenticateIoTDevice` berhasil mengautentikasi perangkat:
1. `TenantContext` dikunci secara ketat ke `$device->vendor_id` (`bypass = false`).
2. Pada endpoint `POST /api/v1/iot/events`, `DeviceAuthApiController` memvalidasi bahwa `location_id` dan `gate_id` yang dikirim perangkat benar-benar berada di bawah `vendor_id` dan `location_id` milik perangkat tersebut.
3. Jika perangkat Vendor A mencoba mengirim event untuk `gate_id` atau `location_id` milik Vendor B (atau lokasi lain), request langsung ditolak dengan **`403 Forbidden`**.
4. Seluruh aktivitas autentikasi dan event perangkat dicatat ke tabel **`device_logs`** dan **`gate_events`**, sementara aksi manajemen kredensial dicatat ke **`audit_logs`**.

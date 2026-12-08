# NUSAPARK — API AUTHENTICATION SPECIFICATION

> **Evaluasi Laravel Sanctum, Desain Tabel `personal_access_tokens`, Siklus Token, Kemampuan (*Abilities*), dan Kontrak Endpoint Autentikasi & Otorisasi API.**

---

## 1. Evaluasi Laravel Sanctum vs Implementasi Repository Aktual

- **Hasil Pemeriksaan Repository**: Paket `laravel/sanctum` **belum terpasang** di `composer.json` (`composer show laravel/*` hanya menampilkan `framework`, `socialite`, `tinker`, `pail`, `pao`, `pint`, `prompts`). Sebelumnya, `Api\AuthController` dan `AuthenticateApiToken` menyimpan token API di `Cache` (`file` driver).
- **Solusi Phase 3 (Sanctum-Compatible Database Token Architecture)**:
  - Agar tetap stabil tanpa mengganti stack/dependensi secara mendadak dan bebas ketergantungan pada file cache yang mudah hilang, dibuat migrasi tabel standar Sanctum **`personal_access_tokens`** (`2026_12_08_000008_create_personal_access_tokens_table.php`) beserta model **`App\Models\PersonalAccessToken`** dan service **`App\Services\Auth\ApiTokenService`**.
  - Apabila `laravel/sanctum` diinstal di fase berikutnya (ketika composer registry tersedia), tabel `personal_access_tokens` dan pola token `{id}|{secret}` + hash `SHA-256` sudah 100% selaras.
  - Tidak menggunakan custom JWT stateless yang tidak bisa dicabut seketika — seluruh token dapat dicabut instan (*immediate revocation*) per token maupun `logout-all`.

---

## 2. Format, Penyimpanan & Keamanan Token

- **Format Token**: `{token_id}|{64_char_random_hex}` (contoh: `14|9f8a...`).
- **Penyimpanan DB**: Hanya **`hash('sha256', $secret)`** yang disimpan di kolom `personal_access_tokens.token`. Plaintext token dikembalikan **satu kali** saat login atau rotasi, tidak pernah disimpan di DB dan tidak pernah ditulis ke log.
- **Metadata Token**:
  - `name`: nama token (mis. `flutter-ops-app`, `tauri-gateway`).
  - `client_type`: `api | web | desktop | flutter | external`.
  - `device_name`: identitas perangkat pengakses.
  - `vendor_id`: konteks tenant terotorisasi (null untuk driver/global admin).
  - `abilities`: daftar ability JSON (default `["*"]` atau spesifik mis. `["vendor:read", "gate:open"]`).
  - `expires_at`, `last_used_at`, `revoked_at`.
- **Verifikasi**: Menggunakan `hash_equals()` di `ApiTokenService::findValidToken()`, memeriksa `!isRevoked() && !isExpired()`, dan menolak akun berstatus `Suspended` atau `Inactive` (`403`).

---

## 3. Daftar Endpoint Autentikasi API

### A. Backward Compatible Endpoints (`/api/*`)
- `POST /api/login` — Login email/phone + password (`ApiLoginTest` kompatibel penuh; menolak kredensial via query params `400`).
- `GET /api/user` (`auth.api`) — Mengembalikan profil user, `roles`, `permissions`, `active_vendor_id`, `authorized_vendor_ids`.
- `POST /api/logout` (`auth.api`) — Mencabut token aktif saat ini.

### B. Centralized Auth V1 Endpoints (`/api/v1/auth/*`)
| Method | Endpoint | Middleware | Fungsi |
|---|---|---|---|
| `POST` | `/api/v1/auth/login` | `api` | Login Web AJAX, Desktop, Flutter; menerima `login`, `password`, `client_type`, `device_name`, `token_name`, `abilities`, `vendor_id`. |
| `GET` | `/api/v1/auth/me` | `auth.api` | Profil pengguna, status, role kanonik, daftar permission efektif, vendor aktif. |
| `POST` | `/api/v1/auth/refresh` | `auth.api` | Rotasi token (mencabut token lama secara atomik dalam DB transaction dan menerbitkan token baru). |
| `POST` | `/api/v1/auth/logout` | `auth.api` | Mencabut token saat ini + mencatat `auth.api_logout` ke `audit_logs`. |
| `POST` | `/api/v1/auth/logout-all` | `auth.api` | Mencabut seluruh token aktif milik user di semua perangkat. |
| `GET` | `/api/v1/auth/tokens` | `auth.api` | Melihat daftar sesi/token aktif milik user (tanpa menampilkan hash token). |
| `DELETE` | `/api/v1/auth/tokens/{id}` | `auth.api` | Mencabut token spesifik berdasarkan ID (hanya milik user sendiri). |

### C. Protected RBAC & Multi-Tenant Endpoints V1 (`/api/v1/*`)
| Method | Endpoint | Middleware | Policy / Rule |
|---|---|---|---|
| `GET/POST/PUT/PATCH/DELETE` | `/api/v1/vehicles*` | `auth.api` | Anti-IDOR kepemilikan `$user->vehicles()`. |
| `GET` | `/api/v1/driver/sessions` & `/{id}` | `auth.api`, `permission:view_own_sessions` | `ParkingSessionPolicy::view` (`user_id` match). |
| `GET` | `/api/v1/vendor/locations` | `auth.api`, `tenant`, `permission:view_vendor_dashboard\|manage_locations` | `VendorScope` otomatis per `vendor_id`. |
| `POST` | `/api/v1/vendor/locations` | `auth.api`, `tenant`, `permission:manage_locations` | `LocationPolicy::create`, `vendor_id` diambil dari `TenantContext`. |
| `GET` | `/api/v1/vendor/transactions` | `auth.api`, `tenant`, `permission:view_transactions\|manage_transactions` | `VendorScope` otomatis. |
| `POST` | `/api/v1/vendor/transactions/{id}/reconcile` | `auth.api`, `tenant`, `permission:manage_transactions` | `TransactionPolicy::reconcile` + `audit_logs`. |
| `POST` | `/api/v1/vendor/gates/{id}/open` | `auth.api`, `tenant`, `permission:open_gate` | `ParkingGatePolicy::control` + buat `GateCommand` + `audit_logs`. |
| `GET` | `/api/v1/vendor/iot-devices` & `/{id}` | `auth.api`, `tenant`, `permission:manage_iot_devices\|manage_platform_iot` | `IoTDevicePolicy::view`. |
| `POST` | `/api/v1/vendor/iot-devices/{id}/credentials/rotate` | `auth.api`, `tenant`, `permission:manage_iot_devices\|manage_platform_iot` | `IoTDevicePolicy::manageCredentials` + rotasi kredensial perangkat. |
| `POST` | `/api/v1/vendor/iot-devices/{id}/credentials/{credentialId}/revoke` | `auth.api`, `tenant`, `permission:manage_iot_devices\|manage_platform_iot` | `IoTDevicePolicy::manageCredentials` + cabut kredensial perangkat. |
| `GET` | `/api/v1/admin/vendors` | `auth.api`, `tenant`, `permission:manage_vendors` | `VendorPolicy::viewAny` (Platform Admin). |

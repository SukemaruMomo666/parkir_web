# NUSAPARK — CENTRAL IDENTITY & ACCESS MANAGEMENT (IAM)

> **Arsitektur Sistem Identitas & Akses Terpusat Phase 3 untuk Website, Desktop Application (Tauri), Flutter Mobile Application, Perangkat IoT, dan Sistem Eksternal.**

---

## 1. Gambaran Umum Arsitektur IAM Terpusat

Seluruh aplikasi dalam ekosistem NusaPark menggunakan **satu sumber identitas terpusat** di backend Laravel 13 (tabel `users`, `vendors`, `vendor_user`, `roles`, `permissions`, `role_permission`, `role_user`, `personal_access_tokens`, `device_credentials`, dan `audit_logs`).

```mermaid
flowchart LR
    WEB["Website Portal<br/>(Session + CSRF + Google OAuth)"] --> AUTH_CORE["NusaPark Central IAM<br/>(Laravel 13 Backend)"]
    DESKTOP["Desktop App (Tauri)<br/>(Browser/PKCE + Scoped Bearer Token)"] --> AUTH_CORE
    FLUTTER["Flutter Mobile App<br/>(Bearer Token + Secure Storage)"] --> AUTH_CORE
    IOT["ESP32-S3 IoT Edge<br/>(X-Device-Id + X-Device-Secret)"] --> AUTH_CORE
    EXT["External Systems<br/>(API Client Credentials)"] --> AUTH_CORE

    AUTH_CORE --> RBAC["RoleRegistry + DB RBAC<br/>(roles / permissions / policies)"]
    AUTH_CORE --> TENANCY["Multi-Tenant Guard<br/>(ResolveTenantContext + VendorScope)"]
    AUTH_CORE --> AUDIT["AuditLogger<br/>(audit_logs — Zero Secrets)"]
```

---

## 2. Website Authentication & Lifecycle (`AuthController`, `GoogleAuthController`)

1. **Login & Throttling**:
   - `POST /login` mendukung email maupun nomor telepon, memverifikasi `Hash::check()`, membatasi percobaan (`RateLimiter` 5/menit per identifier + IP), memblokir akun `Suspended` maupun `Inactive` (`403`), serta meregenerasi session ID.
   - Setelah login berhasil, default `active_vendor_id` diikat ke session (untuk user vendor) dan dicatat ke `audit_logs`.
   - Redirect otomatis sesuai role via `User::dashboardRoute()`:
     - Platform (`super_admin`, `admin_support`, `technical_admin`) → `/admin/dashboard`
     - Vendor (`vendor_owner`, `vendor_manager`, `parking_operator`, `finance_staff`) → `/vendor/dashboard`
     - Driver (`driver`) → `/dashboard`
2. **Registrasi & Google OAuth 2.0**:
   - `POST /register` membuat akun `Driver` aktif.
   - `GoogleAuthController` tetap mempertahankan pemisahan ketat `intent=login` dan `intent=register` berbasis session server, validasi `verified_email`, penolakan akun belum terdaftar pada mode login, serta pencegahan konflik `google_id`.
3. **Forgot Password, Reset Password & Email Verification**:
   - `POST /forgot-password` (`password.email`): throttled, menerbitkan token acak 64 karakter yang disimpan sebagai hash (`Hash::make`) di `password_reset_tokens` tanpa membocorkan eksistensi email.
   - `GET /reset-password/{token}` (`password.reset`) & `POST /reset-password` (`password.update`): verifikasi hash + expiry (`config/nusapark_auth.php`: 60 menit), update password, hapus token.
   - `POST /verify/resend` (`verification.send`) & `GET /verify/{id}/{hash}` (`verification.verify`, middleware `signed`): memverifikasi hash email dan mengisi `email_verified_at`.
4. **Multi-Vendor Context Switching**:
   - `POST /context/vendor` (`context.vendor.switch`, middleware `auth`): memeriksa hak user via `TenantGuardService::assertUserCanAccessVendor($user, $vendorId)` sebelum menyimpan `session('active_vendor_id')`.
5. **Session & Cookie Security**:
   - `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=lax`, CSRF protection aktif pada seluruh route web non-API. *(Catatan operasional: migrasi `GET /logout` ke `POST`-only dijadwalkan bersama update form tombol logout di layout Blade pada fase UI berikutnya agar kompatibilitas layout saat ini tetap terjaga).*

---

## 3. Desktop Application (Tauri) Authentication Planning

Karena Tauri Desktop menggunakan OS WebView + Rust backend lokal tanpa membagikan session cookie browser utama secara langsung:

1. **Alur Login Aman yang Direkomendasikan**:
   - **Fase Awal (Terimplementasi Sekarang)**: Tauri memanggil `POST /api/v1/auth/login` dengan `client_type: "desktop"`, `device_name`, dan `abilities` terbatas (misal `["vendor:read", "gate:open", "gateway:sync"]`), atau membuka system browser untuk login web lalu menukar kode sekali pakai menjadi `PersonalAccessToken` yang terikat pada `vendor_id`.
   - **Fase Lanjutan (OAuth Authorization Code + PKCE)**: Apabila nantinya membutuhkan SSO penuh lewat browser eksternal (termasuk Google OAuth untuk teknisi), gunakan deep-link custom protocol (`nusapark://auth/callback`) dengan `code_challenge` (S256) + `code_verifier` dari Rust backend Tauri, tanpa perlu membangun OAuth server pihak ketiga terpisah sebelum diperlukan.
2. **Penyimpanan & Siklus Token**:
   - Token disimpan di OS Keychain / Credential Vault (via plugin keyring Tauri), **bukan** plaintext JSON/localStorage.
   - TTL default desktop: **14 hari** (`config/nusapark_auth.php: token_ttl_minutes.desktop`), mendukung `POST /api/v1/auth/refresh` (rotasi otomatis sebelum expired) dan `POST /api/v1/auth/logout` / `DELETE /api/v1/auth/tokens/{id}`.
3. **Pembatasan Permission Teknisi**:
   - Teknisi lapangan di Desktop dibatasi ke role `parking_operator` / `technical_admin`, tidak mendapat permission finansial (`manage_transactions`, `manage_billing`).

---

## 4. Flutter Mobile Application Authentication Planning

1. **Login & Secure Storage**:
   - Flutter memanggil `POST /api/v1/auth/login` dengan `client_type: "flutter"`, `device_name`, serta `vendor_id` (opsional jika multi-vendor).
   - Simpan token di **FlutterSecureStorage** (EncryptedSharedPreferences di Android / Keychain di iOS).
2. **Session, Role, Status & Revocation**:
   - Saat aplikasi dibuka (*cold start*), panggil `GET /api/v1/auth/me` untuk menyinkronkan `status` (`Active`/`Inactive`/`Suspended`), `roles`, `permissions`, dan `authorized_vendor_ids`.
   - Jika backend mengembalikan `401` atau `403` (token dicabut atau akun dinonaktifkan), Flutter wajib menghapus secure storage dan mengarahkan ke layar login.
   - TTL default Flutter: **7 hari** (`config/nusapark_auth.php: token_ttl_minutes.flutter`); rotasi berkala via `POST /api/v1/auth/refresh`; daftar sesi aktif dapat dilihat di `GET /api/v1/auth/tokens` dan dicabut satu per satu (`DELETE /api/v1/auth/tokens/{id}`).

---

## 5. Middleware, Policies & Audit Logging

| Komponen | Lokasi | Fungsi |
|---|---|---|
| `AuthenticateApiToken` (`auth.api`) | `app/Http/Middleware/AuthenticateApiToken.php` | Validasi Bearer token (`personal_access_tokens` + fallback legacy cache), blokir akun inactive/suspended (`403`), catat `last_used_at`. |
| `RoleMiddleware` (`role`) | `app/Http/Middleware/RoleMiddleware.php` | Penjaga portal web (`admin`, `vendor`, `driver`), blokir akun inactive/suspended. |
| `ResolveTenantContext` (`tenant`) | `app/Http/Middleware/ResolveTenantContext.php` | Resolusi `vendor_id` resmi (header/route/session/token) tanpa percaya input frontend; tolak akses lintas vendor (`403`). |
| `RequirePermission` (`permission`) | `app/Http/Middleware/RequirePermission.php` | Penegakan permission granular (`permission:open_gate` atau `permission:view_transactions\|manage_transactions`). |
| `CheckTokenAbility` (`ability`) | `app/Http/Middleware/CheckTokenAbility.php` | Penegakan scope token API (`ability:gate:open`). |
| `AuthenticateIoTDevice` (`auth.device`) | `app/Http/Middleware/AuthenticateIoTDevice.php` | Autentikasi perangkat IoT via header `X-Device-Id` + `X-Device-Secret`, tolak credential di query string (`400`). |
| `AuditLogger` | `app/Services/Audit/AuditLogger.php` | Mencatat aksi sensitif ke `audit_logs` dengan redaksi otomatis field `password`, `token`, `secret`, `credential`, `authorization`. |

---

## 6. Strategi Migrasi Role Lama (Backward Compatibility)

- Kolom legacy `users.role` dan `users.account_type` **tidak dihapus** agar kode dan test lama tetap berjalan.
- `RoleRegistry::LEGACY_ROLE_MAP` memetakan string lama (`Super Administrator`, `Tenant Administrator`, `Operations Manager`, `Finance Manager`, `Field Attendant`, `Field Technician`, `Registered Driver`, `Corporate Fleet Driver`) serta slug Phase 2 (`platform_support`, `tenant_admin`, `ops_manager`, `field_technician`, `finance_manager`, `registered_driver`) ke 8 slug kanonik Phase 3 (`super_admin`, `admin_support`, `technical_admin`, `vendor_owner`, `vendor_manager`, `parking_operator`, `finance_staff`, `driver`).
- `RbacSeeder` melakukan `updateOrCreate` pada 8 role kanonik dan 35 permission tanpa menghapus baris lama yang mungkin masih direferensikan data eksisting.

# NUSAPARK — SECURITY, AUTHENTICATION & MULTI-TENANT ISOLATION ARCHITECTURE

> **Rancangan Pertahanan Berlapis (*Defense-in-Depth*) untuk Aplikasi Web, Desktop, Flutter Mobile, Perangkat IoT, dan Sistem Eksternal.**

---

## 1. Threat Model Spesifik Platform NusaPark

Sebagai platform Smart Parking SaaS + IoT + Finansial, NusaPark menghadapi 5 ancaman utama:
1. **Cross-Tenant Data Breach (Kebocoran Antar-Vendor)**: Vendor A membaca/memodifikasi data lokasi, transaksi, staf, atau perangkat IoT milik Vendor B (saat ini terjadi karena `VendorService` memakai cache key global `*_vdr_jkt_01`).
2. **Unauthorized Physical Barrier Actuation**: Pihak tidak berwenang memicu pembukaan palang parkir (`Servo SG90`) melalui spoofing API, MQTT injection, atau replay attack.
3. **Financial & Payment Bypass**: Manipulasi nominal tarif, replay webhook pembayaran, atau penyalahgunaan endpoint simulasi pembayaran (`POST /payment/simulate` yang saat ini belum memiliki guard environment).
4. **Privilege Escalation & Account Takeover**: Manipulasi role/vendor_id pada payload, auto-linking OAuth pada akun admin tanpa verifikasi kuat, atau backdoor password demo (`ProfileService.php:248`).
5. **IoT Edge & Network Compromise**: Penyerangan perangkat ESP32-S3 di lokasi parkir untuk melompat ke jaringan internal kantor/kasir.

---

## 2. Arsitektur Autentikasi Terpusat per Jenis Klien

| Klien | Mekanisme Autentikasi | Penyimpanan & Siklus Token |
|---|---|---|
| **Website (Driver, Vendor, Super Admin)** | Laravel Session Auth (`web` guard) + CSRF Token + Google OAuth 2.0 (Socialite) | Session disimpan di `database` / `redis` dengan `SESSION_ENCRYPT=true`, `HttpOnly`, `SameSite=Lax`, `Secure` (prod). Logout wajib `POST` + `@csrf`. |
| **Website AJAX / SPA Components** | `auth:sanctum` stateful cookie atau Bearer Token V1 | Menggunakan endpoint `/api/v1/*` terstandar dengan CSRF/Bearer terpadu. |
| **Flutter Mobile App** | **Laravel Sanctum Personal Access Token** (`personal_access_tokens`) | Token scoped (`abilities`), expiry terkonfigurasi (mis. 7 hari + mekanisme refresh/re-auth), tersimpan di Flutter Secure Storage (Keychain/Keystore). |
| **Desktop Local Gateway** | Sanctum Device/Gateway Token + `gateway_uid` binding | Token bertipe `gateway` dengan abilities terbatas pada `/api/v1/gateway/*` dan terikat ke 1 `vendor_id` & `location_id`. |
| **IoT Devices (ESP32-S3 CAM)** | Per-device `device_uid` + Secret (MQTT TLS Auth + HMAC-SHA256 payload signature) | Tidak memakai user session. Secret di-hash di DB; dapat dirotasi dari Vendor/Desktop portal. |
| **External Parking Systems** | `api_clients` (`client_id` + `client_secret` hash + optional IP Allowlist + HMAC Webhook) | Secret hanya ditampilkan sekali saat pembuatan/rotasi (hash SHA-256/bcrypt di DB). |

### Penguatan Google OAuth (`GoogleAuthController.php`)
- Mempertahankan pemisahan `intent=login` vs `intent=register` berbasis session server yang sudah berjalan baik.
- **Aturan Tambahan untuk Akun Privileged (`Super Admin`, `Vendor Staff`)**:
  - Jika akun lokal `Super Admin` / `Vendor Admin` belum memiliki `google_id`, penautan otomatis saat login Google sebaiknya dibatasi atau mewajibkan konfirmasi password lokal / verifikasi dari halaman Security Profile terlebih dahulu agar email takeover tidak langsung membuka akses root platform.

---

## 3. Arsitektur Role-Based Access Control (RBAC)

Menggantikan pengecekan string rapuh (`str_contains(strtolower($this->role), 'super admin')`) dengan **RBAC Terstruktur Berbasis Database (`roles`, `permissions`, `role_permission`, `user_roles`)**:

### Matriks Role & Akses Lintas Aplikasi

| Role | Scope | Web Portal | Desktop App | Flutter Mobile App | Kontrol Palang (`gate.command.*`) |
|---|---|---|---|---|---|
| **Super Administrator** | Platform Global | `/admin/*` (semua vendor via audit) + `/vendor/*` (diagnostic) | Full System & API Monitor | Monitoring Nasional + Emergency Override | Ya (dengan audit log wajib) |
| **Platform Support / Ops** | Platform Global (Terbatas) | `/admin/alerts`, `/incidents`, `/system-health` | Log & Health Monitor | Monitoring Alert | Tidak (read-only) |
| **Tenant Administrator (Vendor Owner)** | 1 `vendor_id` | `/vendor/*` penuh untuk tenant sendiri | Full Site Gateway & MikroTik | Monitoring lokasi sendiri + Gate Control | Ya (lokasi milik vendor sendiri) |
| **Operations Manager** | 1 `vendor_id` (atau N lokasi) | `/vendor/locations..sessions`, gates, anpr, iot | Konfigurasi Device & Gateway | Monitoring & Gate Control lokasi binaan | Ya (lokasi binaan) |
| **Finance Manager** | 1 `vendor_id` | `/vendor/transactions`, `revenue`, `reports`, `billing` | Tidak (atau read-only log keuangan) | Ringkasan transaksi (opsional) | **Tidak** |
| **Field Technician / Attendant** | 1 `vendor_id` (lokasi spesifik) | `/vendor/gates`, `iot-devices`, `anpr`, `parking-sessions` | Local Gateway, MikroTik, Device Mgmt | **Target Utama:** Monitoring ESP32, Gate, Magnetic Sensor, ANPR, Gate Control | Ya (terikat lokasi tugas) |
| **Registered Driver** | Global (`user_id` sendiri) | `/dashboard`, `/app/search`, `/vehicles`, `/payment`, `/history`, `/profile` | **Tidak** | *(Jika nantinya ada mode driver, hanya data sendiri)* | **Tidak** |

---

## 4. Strategi Pertahanan Berlapis Multi-Tenant (*5-Layer Isolation*)

```mermaid
flowchart TD
    REQ["Incoming Request (Web / API V1)"] --> L1["Layer 1: Auth & Account Status Check<br/>(Sanctum/Session + isActive() != Suspended)"]
    L1 --> L2["Layer 2: ResolveTenantContext Middleware<br/>Bind vendor_id dari Auth::user() / Token<br/>(Tolak manipulasi vendor_id dari payload)"]
    L2 --> L3["Layer 3: RBAC Permission & Policy Check<br/>Gate/Policy memverifikasi permission + model.vendor_id === context.vendor_id"]
    L3 --> L4["Layer 4: Eloquent BelongsToVendor Global Scope<br/>Otomatis menyuntikkan WHERE vendor_id = ? pada seluruh query"]
    L4 --> L5["Layer 5: Namespaced Cache, Reverb Channels & MQTT ACL<br/>tenant:{vendor_id}:... | private-vendor.{vendor_id}.* | nusapark/v1/{vendor_code}/..."]
```

1. **Jangan Pernah Percaya Input Klien untuk `vendor_id`**:
   - Untuk user Vendor/Staff, `vendor_id` **selalu** diambil dari `Auth::user()->primary_vendor_id` (atau relasi `vendor_staff`), bukan dari form input, query string, atau JSON body.
2. **Eloquent Global Scope (`VendorScope`)**:
   - Semua model operasional memakai trait `BelongsToVendor`. Jika context tenant aktif, setiap `SELECT/UPDATE/DELETE` otomatis dibatasi oleh `WHERE vendor_id = ?`.
   - `Super Admin` memakai metode eksplisit `Model::forAllVendors()` (`withoutGlobalScope(VendorScope::class)`) hanya di layanan Admin yang memang didesain untuk tampilan agregat nasional.
3. **Pencegahan IDOR pada Relasi Bersarang**:
   - Semua Foreign Key anak (mis. `location_id` saat membuat `parking_area`, `gate_id` saat menambah `iot_device`) divalidasi dengan `Rule::exists('locations', 'id')->where('vendor_id', $tenantId)`.
4. **Driver Lintas Vendor Tanpa Kebocoran**:
   - Driver memiliki `vendor_id = NULL`. Driver membaca katalog publik lokasi melalui *Read-Only DTO/Resource* (`PublicLocationResource`) yang hanya mengekspos nama, alamat, koordinat, jam buka, tarif publik, dan jumlah slot tersedia — tidak pernah mengekspos data `vendors`, `vendor_staff`, `iot_devices`, `transactions` vendor, atau sesi kendaraan lain.
5. **Isolasi Cache, Storage & Real-Time Channels**:
   - Seluruh cache key wajib menyertakan prefix tenant atau user: `tenant:{vendor_id}:...` atau `user:{user_id}:...`.
   - File snapshot ANPR disimpan di private object storage (`storage/app/private/anpr/{vendor_id}/{location_id}/...`) dan hanya dapat diakses via signed temporary URL setelah otorisasi Policy.

---

## 5. Keamanan Jaringan & IoT (MikroTik + WireGuard)

- **Segmentasi VLAN Site**:
  - `VLAN 10 (Management)`: Desktop Local Gateway, Workstation Admin.
  - `VLAN 20 (POS/External)`: Sistem Parkir Eksternal.
  - `VLAN 30 (IoT Edge)`: ESP32-S3 CAM OV5640 & perangkat gate. Firewall MikroTik memblokir koneksi antar-client (*client isolation*) dan memblokir akses internet langsung dari VLAN 30; hanya mengizinkan port MQTT/HTTPS menuju Desktop Local Gateway atau endpoint terowongan WireGuard.
- **Transport Encryption**:
  - Komunikasi publik wajib HTTPS/TLS 1.2+.
  - Koneksi Site (MikroTik/Desktop Gateway) ke Cloud Backend melewati **WireGuard VPN** atau **HTTPS + MQTTS (TLS)**.

---

## 6. Backlog Remediasi Keamanan Segera (Harus Dikerjakan di Phase 2)

Berdasarkan temuan audit (`PROJECT_AUDIT.md`), item berikut menjadi prioritas #1 sebelum pengembangan fitur baru:

1. **Hapus Password Backdoor & Plaintext Fallback** di `app/Services/ProfileService.php` (baris 248 dan baris 279).
2. **Isolasi/Guard `POST /payment/simulate`** di `app/Http/Controllers/PaymentController.php` & `routes/web.php:103` agar hanya aktif di `local/testing` atau dibatasi ketat.
3. **Hilangkan `GET /logout`** di `routes/web.php:54` dan ubah seluruh tautan `/logout` di komponen Blade menjadi `<form method="POST" action="{{ route('logout') }}">@csrf ... </form>`.
4. **Pasang `laravel/sanctum`** untuk menggantikan API token berbasis file cache (`Cache::put("api_token:...")`).
5. **Aktifkan `SESSION_DRIVER=database` (atau `redis`), `SESSION_ENCRYPT=true`**, serta pastikan `.env` production memakai `APP_DEBUG=false` dan password database yang kuat.
6. **Tambahkan `config/cors.php`**, security headers middleware (`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `HSTS` di prod), dan validasi input pada 18+ method mutasi controller yang belum divalidasi.
7. **Selesaikan Split-Brain & Kebocoran Cache**:
   - Putuskan ketergantungan `VehicleController` pada `user_vehicles_alex` (`VehicleService.php:284`) dan `NotificationService` pada `user_notifications_alex`.
   - Hapus key statis `*_vdr_jkt_01` di `VendorService.php` saat migrasi ke tabel database multi-tenant.

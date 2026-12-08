# NUSAPARK — CURRENT SYSTEM STATE (KONDISI IMPLEMENTASI SAAT INI)

> **Dokumen ini memisahkan secara tegas fitur yang benar-benar berfungsi (Database-Backed), fitur parsial/hybrid, dan fitur yang masih berupa UI Prototype / Mock Cache.**

---

## 1. Peta Status Implementasi Sistem Saat Ini

```mermaid
flowchart LR
    subgraph Clients["Browser Clients"]
        PUB["Public Web Pages<br/>(/, /search, /locations, /pricing, /faq)"]
        DRV["Driver Portal<br/>(/dashboard, /vehicles, /payment, ...)"]
        VND["Vendor Portal<br/>(/vendor/* - 15 modul)"]
        ADM["Admin Portal<br/>(/admin/* - 17 modul)"]
    end

    subgraph ApiClient["API Clients (Postman / Mobile Draft)"]
        API["REST API<br/>(/api/login, /api/v1/vehicles)"]
    end

    subgraph Controllers["Controllers & Routes"]
        C_AUTH["AuthController &<br/>GoogleAuthController"]
        C_DRV["Driver Controllers<br/>(Vehicle, Payment, History, Notification, Profile)"]
        C_VND["VendorController (2.979L)<br/>+ 19 /api/vendor/* web routes"]
        C_ADM["AdminController (3.590L)<br/>+ 17 /api/admin/* web routes"]
        C_API["Api\AuthController &<br/>VehicleApiController"]
    end

    subgraph Storage["Actual Storage Layers"]
        DB[("MySQL: smart_parkir<br/>Hanya tabel: users, vehicles,<br/>sessions, cache, jobs")]
        CACHE[("File Cache<br/>storage/framework/cache<br/>(Mock State & API Tokens)")]
        STATIC["Hardcoded PHP Arrays &<br/>Blade/JS Mock Data"]
    end

    PUB --> STATIC
    DRV --> C_DRV
    C_DRV -->|"ProfileService (partial)"| DB
    C_DRV -->|"VehicleService, NotificationService, PaymentService"| CACHE
    C_DRV -->|"HistoryService & Closure Views"| STATIC

    VND --> C_VND -->|"VendorService (17 keys *_vdr_jkt_01)"| CACHE
    ADM --> C_ADM -->|"AdminService (16 modul)"| CACHE
    ADM -->|"systemHealth() PDO & jobs count"| DB

    PUB --> C_AUTH --> DB
    API --> C_API -->|"User & Vehicle CRUD"| DB
    API -->|"Bearer SHA-256 Token (30d)"| CACHE
```

---

## 2. Klasifikasi Fitur Aktual

### A. Fitur yang Benar-Benar Berfungsi (Database-Backed)

1. **Web Authentication (`AuthController.php`, `routes/web.php`)**
   - Registrasi akun driver baru (`POST /register`) menyimpan record ke tabel `users` dengan `Hash::make()`, `account_type = 'Driver'`, `role = 'Registered Driver'`.
   - Login (`POST /login`) mendukung email maupun nomor telepon (`phone`), dilengkapi rate limiting 5 percobaan/menit, validasi status `Suspended`, regenerasi session ID, pencatatan `last_login_at` & `last_login_ip`, serta redirect otomatis sesuai role (`dashboardRoute()`).
   - `RoleMiddleware` memproteksi grup route `/dashboard` (`role:driver`), `/vendor/*` (`role:vendor`), dan `/admin/*` (`role:admin`).
2. **Google OAuth 2.0 (`GoogleAuthController.php`)**
   - Integrasi Laravel Socialite dengan pemisahan intent `login` vs `register` berbasis session server.
   - Memverifikasi status email terverifikasi Google, menolak login akun yang belum terdaftar, mencegah duplikasi saat register, menolak akun `Suspended`, menautkan `google_id` ke akun lokal yang cocok emailnya sambil mempertahankan role aslinya (`Super Admin`, `Vendor`, `Driver`).
3. **REST API Authentication (`Api\AuthController.php`, `AuthenticateApiToken.php`)**
   - `POST /api/login`: Validasi kredensial via DB `users`, tolak kredensial via query params (`400`), rate limit, tolak akun `Suspended` (`403`), menghasilkan token acak 64 hex dengan hash SHA-256 tersimpan di Cache.
   - `GET /api/user` & `POST /api/logout`: Validasi Bearer token dan pencabutan token.
4. **REST API V1 Driver Vehicle Management (`Api\V1\VehicleApiController.php`)**
   - **Satu-satunya modul domain bisnis yang 100% terhubung ke database secara penuh**: `GET /api/v1/vehicles` (paginasi), `POST /api/v1/vehicles` (auto-default untuk kendaraan pertama + normalisasi pelat), `GET /api/v1/vehicles/{id}`, `PUT/PATCH /api/v1/vehicles/{id}`, `PATCH /api/v1/vehicles/{id}/default`, `DELETE /api/v1/vehicles/{id}` (auto-promosi kendaraan berikutnya).
   - Menggunakan FormRequest (`StoreVehicleRequest`, `UpdateVehicleRequest`), API Resource (`VehicleResource`), transaksi DB (`DB::transaction`), dan Anti-IDOR (`$user->vehicles()->find($id)`).

---

### B. Fitur Hybrid / Parsial (Sebagian DB, Sebagian Cache/Hardcoded)

1. **Driver Profile (`ProfileController.php` & `ProfileService.php`)**
   - **Terhubung DB**: Pembacaan & pembaruan `name`, `email`, `phone`, serta pembaruan `password` pada tabel `users`.
   - **Belum di DB (Cache)**: `id_card` dan `preferences` (`notify_session`, `notify_reservation`, `notify_payment`, `notify_promo`) disimpan di `Cache::get('user_profile_meta_' . $user->id)`.
   - **Ketergantungan Mock**: Halaman `/profile` masih menyuntikkan `VehicleService` dan `NotificationService` yang berbasis mock cache global.
2. **Super Admin System Health (`AdminController::systemHealth`, `AdminService.php:9548-9598`)**
   - Melakukan query nyata ke `DB::connection()->getPdo()`, serta menghitung baris pada tabel `jobs` dan `failed_jobs`.
   - Namun metrik CPU, memory, latency service, Redis/MQTT node, dan riwayat downtime tetap berupa data simulasi di `superadmin_system_health_telemetry_v1`.

---

### C. Fitur UI Prototype / Cache Mock (Belum Terhubung Database)

1. **Public Pages (`/`, `/search`, `/locations`, `/location-detail`, `/pricing`, `/how-it-works`, `/faq`)**
   - Seluruh daftar lokasi parkir (Mall XYZ, Grand Indonesia, Senayan City, dll.), tarif, ketersediaan slot, dan peta Leaflet OpenStreetMap (`components/parking-discovery.blade.php`) bersumber dari HTML statis dan array JavaScript lokal.
2. **Driver Portal (`/dashboard`, `/app/search`, `/parking-map`, `/active-parking`, `/reservations`, `/payment`, `/history`, `/vehicles`, `/notifications`)**
   - `/dashboard`, `/active-parking`, `/reservations`, `/parking-map` adalah route closure tanpa controller yang mengembalikan view dengan data dummy hardcoded (`Mall XYZ Jakarta`, `B 1234 XYZ`, `Rp 12.000`). Aksi konfirmasi reservasi di `reservations.blade.php` hanya menampilkan JS `alert()`.
   - `/vehicles` (`VehicleController` + `VehicleService`) berjalan di atas cache global `user_vehicles_alex` — tidak membaca atau menulis ke tabel `vehicles` di MySQL.
   - `/payment` (`PaymentController` + `PaymentService`) menghasilkan payload QRIS sintetis di cache `payment_intent_*` dan `trx_*` dengan harga hardcoded (`Rp 12.000` session / `Rp 15.000` reservation).
   - `/history` (`HistoryController` + `HistoryService`) mengembalikan 6 record array statis (dengan pembacaan status bayar dari cache Page 15).
   - `/notifications` (`NotificationController` + `NotificationService`) menyimpan 5 notifikasi dummy di cache global `user_notifications_alex`.
   - `/forgot-password` & `/verify` di `auth.blade.php` hanya simulasi `setTimeout()` JavaScript tanpa backend.
3. **Vendor Portal (`/vendor/*` — 15 Halaman Aktif + 1 Placeholder)**
   - Dashboard, Locations, Parking Areas, Parking Map, Parking Slots, Barrier Gates (termasuk simulasi buka/tutup gate), ANPR Cameras & Events, IoT Devices, Parking Sessions, Transactions, Revenue, Reports, Operator Staff, Billing & Invoices, Notifications, Settings.
   - **Seluruh 15 modul menggunakan 17 key Cache dengan akhiran `_vdr_jkt_01`** dalam `VendorService.php`. Perubahan CRUD (menambah lokasi, mengubah tarif, memicu perintah gate, menambah staf) hanya bertahan di file cache hingga cache kedaluwarsa/dihapus, dan tidak mengubah `users` maupun portal Admin/Driver.
   - Modul **Subscription Vendor** belum ada (tautan sidebar mengarah ke `/vendor/dashboard?notice=subscription_planned`).
4. **Super Admin Portal (`/admin/*` — 17 Halaman)**
   - National Dashboard, Indonesia Map (Leaflet CartoDB), Tenant Management, Location Management, User Management, IoT Monitoring, Transaction Monitoring, Revenue Analytics, Subscriptions, Billing Platform, System Health, Operational Alerts, Incident Management, API Management, Audit Logs, Roles & Permissions, Platform Settings.
   - **Seluruh CRUD dan tabel berasal dari array cache `AdminService.php`**. Menambah user di `/admin/users` tidak membuat user di tabel `users` MySQL; menerbitkan API Client di `/admin/api-management` tidak memvalidasi request API nyata.

---

## 3. Kondisi Split-Brain & Ketidaksinkronan Data Antar Komponen

| Entitas | Sumber A | Sumber B | Dampak Saat Ini |
|---|---|---|---|
| **Vehicles** | `VehicleApiController` -> MySQL `vehicles` | `VehicleController` -> Cache `user_vehicles_alex` | Kendaraan yang ditambah via Mobile/Postman API tidak muncul di Web `/vehicles`, dan sebaliknya. |
| **Users & Staff** | `AuthController` -> MySQL `users` | `AdminService` (`superadmin_national_users_v2`) & `VendorService` (`vendor_staff_vdr_jkt_01`) | User yang didaftarkan tidak muncul di `/admin/users`; staf yang ditambah di `/vendor/staff` tidak bisa login. |
| **Vendor ID Format** | `DevDemoUserSeeder` memakai `'vnd-01'` dan `'platform'` | `VendorService` memakai `'vdr_jkt_01'`, `AdminService` memakai `'vdr-jkt-01'` | Tidak ada format ID tenant yang seragam antara DB seeder dan mock services. |
| **Fallback User Identity** | `auth-navbar.blade.php` & `dashboard.blade.php` fallback `'Prabu'` | `ProfileService` & `VehicleService` fallback `'Alex Chandra'` / `'alex'` | Identitas fallback demo tidak konsisten di seluruh kode. |
| **Payment & History** | `PaymentService` (`SES-20261011-0984`) | `HistoryService` (`SES-20261011-8934` vs `0984`) | Referensi sesi aktif sempat bercabang (`0984` dan `8934`) dan tidak tersinkron ke `VendorService` atau `AdminService`. |

---

## 4. Aset Visual & Identitas Desain yang Harus Dipertahankan

Audit frontend mengonfirmasi identitas visual NusaPark sudah matang dan konsisten:
- **Palet Warna (`resources/css/app.css`)**:
  - `--primary`: `#0F172A` (Slate 900)
  - `--accent`: `#2563EB` (Blue 600), `--accent-hover`: `#1D4ED8`
  - `--background`: `#F8FAFC`, `--surface`: `#FFFFFF`, `--border`: `#E2E8F0`
  - Status: `--success` `#10B981`, `--warning` `#F59E0B`, `--danger` `#EF4444`
  - Super Admin Command Center: Dark Navy Sidebar `#0B1120` dengan aksen Indigo `#4F46E5` (`indigo-600`).
- **Tipografi**: `Plus Jakarta Sans` (heading/UI), `Inter` (body), `JetBrains Mono` (pelat nomor, kode gate, ID transaksi, metrik latency).
- **Aset Gambar (`public/images/`)**: Sudah tersedia ilustrasi lokal lengkap (`vehicles-header-anpr.png`, `dashboard-skyline.png`, `mall-xyz.jpg`, `veh-car.png`, `veh-ev.png`, `veh-moto.png`, dll.) dan aset peta Leaflet + OpenStreetMap.
- **Prinsip Transisi Fase Berikutnya**: Pertahankan seluruh tata letak, kartu metrik, gaya sidebar/topbar, dan komponen visual yang sudah ada; gantikan sumber datanya secara bertahap dari Cache/Array statis ke API & Database nyata.

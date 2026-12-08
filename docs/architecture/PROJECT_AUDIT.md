# NUSAPARK — FULL PROJECT AUDIT REPORT

> **Tanggal Audit:** 8 Desember 2026  
> **Lingkup:** Phase 1 — Audit Menyeluruh Repository (`c:\laragon\www\parkir_web`)  
> **Status:** Read-Only Audit (Tidak ada kode, migration, route, atau database yang diubah)

---

## Ringkasan Eksekutif

Repository **NusaPark** dibangun di atas **Laravel 13 (`^13.17`)**, **PHP 8.4.13 CLI** (`composer.json` mensyaratkan `^8.3`), **Blade Templates**, **Tailwind CSS v4**, dan **Vite 8**. Secara tampilan antarmuka (UI/UX), platform sudah memiliki cakupan halaman yang sangat lengkap untuk 4 permukaan: **Public Marketing/Discovery**, **Driver Portal**, **Vendor Portal**, dan **Super Admin Portal**, serta **REST API** dasar untuk autentikasi dan CRUD kendaraan.

Namun, hasil pemeriksaan kode aktual menunjukkan **kesenjangan arsitektur yang sangat besar** antara tampilan UI dengan lapisan persistence/backend:
1. **Hanya 2 domain model (`User`, `Vehicle`) dan 6 file migration** yang tersedia; **17 dari 19 modul bisnis inti** belum memiliki tabel database maupun model Eloquent sama sekali.
2. **God Controllers & God Services berbasis Cache Mock**: `VendorController.php` (2.979 baris) + `VendorService.php` (10.421 baris) dan `AdminController.php` (3.590 baris) + `AdminService.php` (14.298 baris) hampir seluruhnya menyimpan data dummy di Laravel `Cache` menggunakan key statis (`*_vdr_jkt_01` untuk Vendor, `superadmin_*` untuk Admin).
3. **Split-Brain & Kebocoran Lintas Pengguna/Tenant**:
   - Web `/vehicles` (`VehicleController` + `VehicleService`) menggunakan key cache global `user_vehicles_alex`, terputus dari tabel database `vehicles` yang justru sudah dipakai oleh API `/api/v1/vehicles` (`VehicleApiController`).
   - Portal Vendor tidak memiliki isolasi tenant (`vendor_id` tidak dibaca dari `Auth::user()`), sehingga seluruh akun vendor berbagi data `vdr-jkt-01`.
4. **Temuan Keamanan Kritis**: Backdoor password demo di `ProfileService.php` (L248), penyimpanan plaintext password di fallback cache (`ProfileService.php` L279), endpoint simulasi pembayaran (`POST /payment/simulate`) tanpa guard environment, logout via `GET`, dan 37 endpoint `/api/*` yang diletakkan di `routes/web.php`.

---

## A. Project Structure Audit

### 1. Inventaris Direktori & Ukuran Kode

| Direktori / File | Jumlah | Temuan Utama |
|---|---:|---|
| `app/Models/` | 2 | Hanya `User.php` (154 baris) dan `Vehicle.php` (77 baris). |
| `app/Http/Controllers/` | 11 | Termasuk `VendorController.php` (2.979 baris) & `AdminController.php` (3.590 baris). |
| `app/Http/Middleware/` | 2 | `AuthenticateApiToken.php` (63 baris), `RoleMiddleware.php` (84 baris). |
| `app/Http/Requests/Api/` | 2 | `StoreVehicleRequest.php`, `UpdateVehicleRequest.php` (hanya untuk API V1 Vehicles). |
| `app/Http/Resources/` | 1 | `VehicleResource.php` (hanya untuk API V1 Vehicles). |
| `app/Services/` | 7 | `AdminService.php` (**14.298 baris** / 644 KB), `VendorService.php` (**10.421 baris** / 468 KB), dan 5 service driver (299–360 baris). |
| `app/Policies/`, `Events/`, `Listeners/`, `Jobs/` | 0 | Belum ada sama sekali. |
| `database/migrations/` | 6 | 3 bawaan Laravel + 2 modifikasi `users` (1 duplikat/redundan) + 1 tabel `vehicles`. |
| `database/seeders/` | 2 | `DatabaseSeeder.php`, `DevDemoUserSeeder.php`. |
| `resources/views/` | 58 | 18 root views, 17 `admin/*`, 16 `vendor/*`, 4 `components/*`, 3 `components/layouts/*`. |
| `public/css/` | 9 | Legacy stylesheets terpisah (`style.css`, `search.css`, `locations.css`, `parking-map.css`, `location-detail.css`, `auth.css`, `pricing.css`, `faq.css`, `how-it-works.css`). |
| `tests/Feature/` & `Unit/` | 7 | `AuthenticationTest`, `GoogleOAuthTest`, `ApiLoginTest`, `ApiVehicleCrudTest`, `ProfileTest`, `ExampleTest`, `Unit/ExampleTest`. |

### 2. Dependencies (`composer.json` & `package.json`)

- **Backend (`composer.json`)**:
  - Terpasang: `php: ^8.3` (lingkungan CLI aktual: `PHP 8.4.13`), `laravel/framework: ^13.17`, `laravel/socialite: ^5.31`, `laravel/tinker: ^3.0`.
  - Dev: `phpunit/phpunit: ^12.5.12`, `laravel/pint: ^1.27`, `laravel/pail: ^1.2.5`, `laravel/pao: ^1.0.6`, `mockery/mockery: ^1.6`, `fakerphp/faker: ^1.23`, `nunomaduro/collision: ^8.6`.
  - **Belum Terpasang (dibutuhkan arsitektur target)**: `laravel/sanctum` (sudah direferensikan secara defensif di `AuthenticateApiToken.php:37` dan `Api\AuthController.php:199`, tetapi package belum ada), `laravel/reverb` (WebSocket real-time), package RBAC/Permission atau modul RBAC DB, MQTT client (`php-mqtt/client`), queue monitoring (`laravel/horizon` bila memakai Redis).
- **Frontend (`package.json`)**:
  - Terpasang: `tailwindcss: ^4.0.0`, `@tailwindcss/vite: ^4.0.0`, `vite: ^8.0.0`, `laravel-vite-plugin: ^3.1`, `concurrently: ^10.0.3`.
  - `resources/js/app.js` hanya berisi komentar `//` (kosong); seluruh interaktivitas ditulis sebagai inline `<script>` pada file Blade.

### 3. Konfigurasi & Environment (`.env` vs `.env.example` vs `config/`)

- **Konfigurasi Aktual (`.env`)**:
  - `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=smart_parkir`, `DB_USERNAME=root`, `DB_PASSWORD=` (kosong).
  - `SESSION_DRIVER=file`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, `BROADCAST_CONNECTION=log`, `MAIL_MAILER=log`, `APP_DEBUG=true`.
  - `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, dan `GOOGLE_REDIRECT_URI=http://localhost:8000/auth/google/callback` sudah dikonfigurasi di `.env` dan `config/services.php:38-42`.
- **Ketidaksesuaian `.env.example`**: Masih memakai `DB_CONNECTION=sqlite`, `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, serta belum mencantumkan variabel `GOOGLE_*`.
- **File Tidak Standar / Duplikat di Root**:
  - `extract.php`: skrip sekali pakai yang mengekstrak baris 16–669 dari `resources/views/search.blade.php` ke `resources/views/components/parking-discovery.blade.php`.
  - `setup.ps1` & `install_boost.ps1`: skrip setup awal proyek.
  - `AGENTS.md` dan `CLAUDE.md`: isi identik (instruksi bootstrap Laravel Boost).
  - `README.md`: terdeteksi sebagai berkas HTML (`3736 bytes`), bukan markdown dokumentasi project NusaPark.
  - `config/cors.php`: tidak ditemukan (berpotensi menghambat Flutter Web / Desktop / client lintas origin).

### 4. Code Smells & Duplikasi

- `app/Models/User.php` (L13–51): Menduplikasi deklarasi mass-assignment dan hidden properties menggunakan atribut PHP 8 Laravel 13 (`#[Fillable]`, `#[Hidden]`) sekaligus properti klasik (`protected $fillable`, `protected $hidden`).
- `app/Http/Controllers/VendorController.php` (2.979 baris) & `app/Services/VendorService.php` (10.421 baris): Pola *God Object* — seluruh 15+ modul operasional vendor berada dalam satu controller dan satu service.
- `app/Http/Controllers/AdminController.php` (3.590 baris) & `app/Services/AdminService.php` (14.298 baris): Pola *God Object* — seluruh 17 modul Super Admin berada dalam satu controller dan satu service.
- `app/Http/Controllers/PaymentController.php` (L25–28) & `HistoryController.php` (L25–28): Terdapat dead code `$isAuthenticated = true; if (!$isAuthenticated) return redirect('/login');`.

---

## B. Database Audit

### 1. Migration & Tabel yang Benar-Benar Tersedia

1. `database/migrations/0001_01_01_000000_create_users_table.php` — Membuat tabel `users`, `password_reset_tokens`, dan `sessions`. **Catatan:** Tabel `users` di sini sudah langsung mendefinisikan kolom `phone`, `account_type`, `role`, `vendor_id`, `status`, `last_login_at`, `last_login_ip`.
2. `database/migrations/0001_01_01_000001_create_cache_table.php` — Membuat `cache` dan `cache_locks`.
3. `database/migrations/0001_01_01_000002_create_jobs_table.php` — Membuat `jobs`, `job_batches`, dan `failed_jobs`.
4. `database/migrations/2026_10_24_000001_add_auth_and_role_fields_to_users_table.php` — **Migration redundan/duplikat**: mencoba menambahkan kolom `phone`, `account_type`, `role`, `vendor_id`, `status`, `last_login_at`, `last_login_ip` yang sudah ada di `0001_01_01_000000`. Jika di-rollback (`down()`), akan menghapus kolom dari migrasi awal.
5. `database/migrations/2026_11_08_000001_add_google_id_to_users_table.php` — Menambahkan `google_id` (`nullable()->unique()`).
6. `database/migrations/2026_11_12_000001_create_vehicles_table.php` — Membuat tabel `vehicles` dengan FK `user_id -> users.id` (`cascadeOnDelete`), `plate_number` (`varchar(20)` unique), index `['user_id', 'is_default']`.

### 2. Kolom Bermasalah & Inkonsistensi Seeder

- **`users.vendor_id`** (`varchar(255) nullable`): Tidak memiliki Foreign Key ke tabel `vendors` (karena tabel belum ada) dan belum terindeks. Nilai tidak konsisten: `DevDemoUserSeeder.php` memakai `'platform'` (L32) dan `'vnd-01'` (L47), sedangkan `VendorService.php` memakai `'vdr_jkt_01'` / `'vdr-jkt-01'` dan `AdminService.php` memakai `'vdr-jkt-01'`, `'vdr-bdg-02'`, dst.
- **`users.account_type`, `users.role`, `users.status`**: Disimpan sebagai string bebas (`varchar(255)`) tanpa tabel master role/permission maupun normalisasi enum.
- **`vehicles.plate_number`**: Memiliki constraint `unique` global. Untuk jangka panjang, jika kendaraan dipindahtangankan atau dihapus sementara (*soft delete*), constraint global keras tanpa `deleted_at` atau kepemilikan aktif dapat menyulitkan registrasi ulang pelat nomor.
- **`DevDemoUserSeeder.php`**: Komentar docblock (L11) menyatakan *"Not invoked automatically by DatabaseSeeder"*, namun `DatabaseSeeder.php:18` memanggil `$this->call(DevDemoUserSeeder::class)`. Akun demo memakai password lemah (`password123`, `12345678`).

### 3. Matriks Status 19 Modul Database yang Diminta

| No | Modul | Model | Migration / Tabel | Sumber Data Aktual | Status |
|---|---|---|---|---|---|
| 1 | **Users** | `App\Models\User` | `users`, `sessions`, `password_reset_tokens` | MySQL (`users`) + Cache meta di `ProfileService` | **Sebagian Berfungsi (DB + Cache meta)** |
| 2 | **Vehicles** | `App\Models\Vehicle` | `vehicles` (FK `user_id`) | API V1 pakai MySQL; Web `/vehicles` pakai Cache `user_vehicles_alex` | **Split-Brain (API=DB, Web=Mock)** |
| 3 | **Vendors** | Tidak ada | Tidak ada | `AdminService::TENANTS_CACHE_KEY`, `VendorService::CACHE_KEY` | **Mock / Cache Only** |
| 4 | **Locations** | Tidak ada | Tidak ada | `VendorService::LOCATIONS_CACHE_KEY`, `AdminService::LOCATIONS_CACHE_KEY`, JS array di Blade | **Mock / Cache Only** |
| 5 | **Parking Areas** | Tidak ada | Tidak ada | `VendorService::AREAS_CACHE_KEY` | **Mock / Cache Only** |
| 6 | **Parking Slots** | Tidak ada | Tidak ada | `VendorService::SLOTS_CACHE_KEY`, JS hardcoded di `parking-map.blade.php` | **Mock / Cache Only** |
| 7 | **Gates** | Tidak ada | Tidak ada | `VendorService::GATES_CACHE_KEY`, `GATE_LOGS_CACHE_KEY` | **Mock / Cache Only** |
| 8 | **Parking Sessions** | Tidak ada | Tidak ada | `VendorService::SESSIONS_CACHE_KEY`, `HistoryService`, `PaymentService` | **Mock / Cache Only** |
| 9 | **Transactions** | Tidak ada | Tidak ada | `VendorService::TRANSACTIONS_CACHE_KEY`, `AdminService::TRANSACTIONS_CACHE_KEY` | **Mock / Cache Only** |
| 10 | **Payments** | Tidak ada | Tidak ada | `PaymentService` (cache `payment_intent_*` & `trx_*`, QRIS dummy string) | **Mock / Cache Only** |
| 11 | **Reservations** | Tidak ada | Tidak ada | Hardcoded di `reservations.blade.php`, `PaymentService`, `HistoryService` | **UI Prototype / Mock Only** |
| 12 | **Notifications** | Tidak ada | Tidak ada | `NotificationService` (`user_notifications_alex`), `VendorService::NOTIFICATIONS_CACHE_KEY` | **Mock / Cache Only** |
| 13 | **IoT Devices** | Tidak ada | Tidak ada | `VendorService::IOT_DEVICES_CACHE_KEY`, `ANPR_*`, `AdminService::IOT_CACHE_KEY` | **Mock / Cache Only** |
| 14 | **Device Logs** | Tidak ada | Tidak ada | `VendorService::IOT_LOGS_CACHE_KEY`, `GATE_LOGS_CACHE_KEY` | **Mock / Cache Only** |
| 15 | **Staff** | Tidak ada | Tidak ada | `VendorService::STAFF_CACHE_KEY` (tidak sinkron ke tabel `users`) | **Mock / Cache Only** |
| 16 | **Subscriptions** | Tidak ada | Tidak ada | `AdminService::SUBSCRIPTION_PLANS_CACHE_KEY`, `SUBSCRIPTIONS_CACHE_KEY` (Vendor: belum ada) | **Mock / Cache Only (Admin) / Missing (Vendor)** |
| 17 | **Billing** | Tidak ada | Tidak ada | `VendorService::INVOICES_CACHE_KEY`, `AdminService::BILLING_*_CACHE_KEY` | **Mock / Cache Only** |
| 18 | **API Management** | Tidak ada | Tidak ada | `AdminService::API_CLIENTS_CACHE_KEY`, `API_REQUEST_LOGS_CACHE_KEY` | **Mock / Cache Only** |
| 19 | **Audit Logs** | Tidak ada | Tidak ada | `AdminService::AUDIT_LOGS_CACHE_KEY` (hanya `last_login_at/ip` yang masuk DB `users`) | **Mock / Cache Only** |

*Catatan tambahan:* Modul pendukung lain yang sudah tampil di UI namun belum memiliki tabel/model DB meliputi **ANPR Events**, **Operational Alerts**, **Incidents**, **Roles & Permissions**, **Platform Settings**, serta komponen visi target (**Local Gateways**, **MikroTik Routers**, **External Parking Systems**).

---

## C. Authentication & Authorization Audit

### 1. Web Authentication (`AuthController.php`)
- Login mendukung email atau nomor telepon (`AuthController.php:67-71`), verifikasi `Hash::check()`, rate limiting 5 percobaan per menit (`RateLimiter::tooManyAttempts`), pengecekan status `Suspended`, serta `session()->regenerate()` setelah login.
- Terdapat proteksi intended URL redirect (`L135-144`) untuk mencegah driver diarahkan ke `/admin/*` atau `/vendor/*`.
- **Celah:**
  - `Route::match(['get', 'post'], '/logout', ...)` (`routes/web.php:54`) dan seluruh layout memakai `<a href="/logout">`, membuka celah **Logout CSRF**.
  - `/forgot-password` dan `/verify` (`auth.blade.php:631-718`) hanya simulasi `setTimeout` di JavaScript (tidak ada endpoint `POST` atau token reset nyata).
  - `Register` (`AuthController.php:218`) langsung mengisi `email_verified_at => now()` tanpa alur verifikasi email aktual.

### 2. API Authentication (`Api\AuthController.php` & `AuthenticateApiToken.php`)
- `POST /api/login` memblokir kredensial di URL query string (L26), melakukan throttling 5/menit, memeriksa `Hash::check()` dan `isSuspended()`.
- **Celah Kritis:**
  - Karena `laravel/sanctum` tidak terpasang, `generateApiToken()` (L204–215) membuat random hex 64 karakter, meng-hash dengan SHA-256, dan menyimpannya ke **`Cache::put("api_token:{$tokenHash}", ..., now()->addDays(30))`** dengan `CACHE_STORE=file`. Akibatnya: token hilang jika `php artisan cache:clear` dijalankan, tidak ada tabel `personal_access_tokens`, tidak ada daftar sesi/perangkat aktif, tidak ada refresh token, dan abilities `['api:access']` tidak pernah diperiksa di middleware.
  - Tidak ada middleware role/scope pada `/api/v1/vehicles` selain `auth.api` (pengguna vendor/admin dengan bearer token juga bisa memanggil endpoint vehicle driver).

### 3. Google OAuth (`GoogleAuthController.php`)
- Sudah mengimplementasikan pemisahan tegas antara `intent=login` dan `intent=register` melalui session server (`google_oauth_intent`), validasi `verified_email`/`email_verified`, penolakan login untuk akun tak terdaftar, pencegahan duplikasi saat registrasi, penolakan akun `Suspended`, serta deteksi konflik `google_id`.
- **Risiko Keamanan:** Pada alur `intent=login` (L158–198), akun lokal yang belum memiliki `google_id` akan otomatis ditautkan hanya berdasarkan kecocokan alamat email (`User::where('email', $googleEmail)`), termasuk akun **Super Admin** dan **Vendor Staff**. Untuk akun berhak istimewa tinggi, auto-linking tanpa konfirmasi password atau MFA dapat memperluas permukaan risiko jika akun Google terkait tidak memakai 2FA atau terjadi salah konfigurasi email.

### 4. Role-Based Access Control & Potensi Akses Lintas Vendor
- `User.php:80-113`: Penentuan peran mengandalkan kecocokan string (`str_contains(strtolower($this->role ?? ''), 'super admin')`, array hardcode `$vendorRoles`).
- `RoleMiddleware.php:48-69`: Hanya memeriksa 3 kategori besar (`admin`, `vendor`, `driver`). Tidak ada pemeriksaan granular permission (misalnya `Field Attendant` vs `Finance Manager` vs `Tenant Administrator` memiliki hak akses persis sama di seluruh portal vendor).
- **Kebocoran Data Lintas Vendor (CRITICAL):**
  - `VendorService.php` (L12–87, L784) menggunakan 17 konstanta cache key statis berakhiran `_vdr_jkt_01` (contoh: `vendor_locations_vdr_jkt_01`, `vendor_gates_vdr_jkt_01`, `vendor_transactions_vdr_jkt_01`, `vendor_staff_vdr_jkt_01`).
  - `VendorController.php` tidak pernah memeriksa `$request->user()->vendor_id`. Akibatnya, Vendor A, Vendor B, maupun akun vendor baru yang dibuat di database akan melihat dan memodifikasi data mock yang sama persis.

### 5. Keamanan Password & Session
- **CRITICAL (`ProfileService.php:248`)**: Terdapat kondisi hardcoded password bypass untuk akun `alex.driver@nusapark.id` yang menerima `['password', 'password123', 'admin123', 'secret123', 'nusapark2026']` tanpa `Hash::check()`.
- **CRITICAL (`ProfileService.php:279`)**: Fallback demo menyimpan password baru dalam bentuk **plaintext** (`$profile['custom_password_plain'] = $new;`).
- `config/session.php` / `.env`: `SESSION_DRIVER=file`, `SESSION_ENCRYPT=false`.

---

## D. Route & Controller Audit

Total route terdaftar (`php artisan route:list`): **227 routes**.

### 1. Ringkasan Status Route

| Kelompok Route | Jumlah | Middleware | Kondisi Aktual |
|---|---:|---|---|
| Public Pages (`routes/web.php` L19–45) | 7 | `web` | Static view closures (`/`, `/search`, `/locations`, `/location-detail`, `/pricing`, `/how-it-works`, `/faq`). Data lokasi hardcoded di Blade/JS. |
| Auth Routes (`routes/web.php` L52–64) | 9 | `web` | `login`, `register`, Google OAuth berfungsi (DB). `forgot-password` & `verify` hanya GET view + mock JS. `logout` mengizinkan GET & POST. |
| Driver Portal (`routes/web.php` L71–130) | 22 | `web`, `auth`, `role:driver` | 5 halaman utama adalah closure view statis (`/dashboard`, `/parking-map`, `/app/search`, `/active-parking`, `/reservations`); `payment`, `history`, `vehicles`, `notifications` memakai Cache/Mock; `profile` hybrid DB+Cache. |
| Vendor Portal (`routes/web.php` L137–248) | 73 | `web`, `auth`, `role:vendor` | Seluruhnya ke `VendorController` -> `VendorService` (100% Cache/Mock `vdr_jkt_01`). Halaman Subscription tidak ada (link ke `/vendor/dashboard?notice=subscription_planned`). |
| Admin Portal (`routes/web.php` L255–393) | 104 | `web`, `auth`, `role:admin` | Seluruhnya ke `AdminController` -> `AdminService` (16/17 modul Cache/Mock; hanya `systemHealth` menyentuh DB PDO & tabel `jobs`/`failed_jobs`). Termasuk 4 redirect alias (`/admin/api`, `/admin/audit`, `/admin/roles`, `/admin/settings`). |
| REST API (`routes/api.php` L18–36) | 10 | `api` (+ `auth.api`) | `/api/login`, `/api/user`, `/api/logout`, dan 7 route `/api/v1/vehicles*`. **100% DB-backed** untuk user & vehicles. |

*(Catatan: `route:list` menghitung 227 route termasuk route internal framework seperti `/up`, `/storage/{path}`, dan method HEAD/OPTIONS yang dipisah Laravel).*

### 2. Endpoint `/api/*` di dalam `routes/web.php` (Duplikasi / Salah Lapisan)
Terdapat **37 route ber-prefix `/api/...`** yang didefinisikan di `routes/web.php` (L122, L143–247, L261–384), antara lain:
- Driver: `GET /api/notifications/unread-count`
- Vendor (19 route): `/api/vendor/stats`, `/api/vendor/locations/{id}`, `/api/vendor/map/{facilityId}`, `/api/vendor/iot-devices/{id}/ping`, dll.
- Admin (17 route): `/api/admin/metrics`, `/api/admin/health`, `/api/admin/locations`, `/api/admin/iot/{id}`, `/api/admin/api-clients/{id}`, dll.

Karena berada di `routes/web.php`, seluruh endpoint ini memakai **session cookie + CSRF**, bukan Bearer token, sehingga **tidak dapat digunakan langsung oleh Desktop App maupun Flutter Mobile App**.

### 3. Mutating Endpoints Tanpa Server-Side Validation

Pemeriksaan terhadap controller mutasi menemukan endpoint berikut tidak memanggil `$request->validate()` atau `Validator::make()`:
- `PaymentController::simulate()` (`PaymentController.php:161`) — Menerima `transaction_id` dan `action` tanpa validasi dan tanpa pengecekan `app()->isLocal()`.
- `VendorController.php`: `destroySlot` (L669), `destroyGate` (L947), `destroyIotDevice` (L1416), `resolveSession` (L1631 — mengambil `$request->input('notes')` mentah), `reconcileTransaction` (L1862 — mengambil `$request->input('notes')` mentah), `destroyStaff` (L2423), `markNotificationRead` (L2743), `markAllNotificationsRead` (L2760), `destroyNotification` (L2801), `resetSettingsDefaults` (L2959).
- `AdminController.php`: `resetUserPassword` (L775), `pingIotDevice` (L937), `verifyGatewayTransaction` (L1168), `toggleSubscriptionAutoRenew` (L1749), `refreshSystemHealth` (L2211), `rotateApiClientSecret` (L2946), `destroyRole` (L3386), `resetPlatformSettings` (L3580).

### 4. Duplikasi & Ketidakkonsistenan Route

- `/profile` dan `/settings` sama-sama memanggil `ProfileController::index` (`routes/web.php:125-126`).
- `/search` (public) dan `/app/search` (driver) merender komponen yang sama (`components/parking-discovery.blade.php`), sementara `auth-navbar.blade.php:41` mengarahkan tombol "Find Parking" ke `/search` (keluar dari shell terautentikasi) alih-alih `/app/search`.
- `AdminController` memiliki 4 route redirect pendek (`/admin/api`, `/admin/audit`, `/admin/roles`, `/admin/settings`), dan inkonsistensi penamaan route `api.admin.roles.detail` (L384) sementara route API admin lainnya ber-prefix `admin.*`.

---

## E. Frontend Audit (58 Blade Views)

### 1. Struktur Layout & Konsistensi

- **Tiga layout berbasis komponen (`resources/views/components/layouts/`)**:
  - `app.blade.php` — Driver Portal (`<html lang="en">`, Vite + `auth-navbar`).
  - `vendor.blade.php` — Vendor Portal (`<html lang="en">`, Vite + sidebar putih + topbar + mobile drawer).
  - `admin.blade.php` — Super Admin Portal (`<html lang="id">`, Vite + dark navy sidebar `#0B1120` + topbar + mobile drawer).
- **Delapan halaman HTML standalone** (tidak memakai `<x-layouts.*>`): `welcome.blade.php`, `search.blade.php`, `locations.blade.php`, `location-detail.blade.php`, `pricing.blade.php`, `how-it-works.blade.php`, `faq.blade.php`, `auth.blade.php`. Semua harus mengulang `<head>`, meta tags, dan `<link>` CSS secara manual.
- **Dual CSS Pipeline**: `resources/css/app.css` mengimpor Tailwind v4 sekaligus `@import '../../public/css/style.css' layer(components);`, sementara halaman public dan `auth`/`parking-map`/`app-search` juga memuat file `public/css/*.css` secara terpisah.
- **Font Loading Tidak Konsisten**: `app.css` mengimpor `Plus Jakarta Sans` + `Inter`; layouts memuat `Plus Jakarta Sans` (+ `JetBrains Mono` di admin) dari Google Fonts CDN; `vite.config.js:11-15` mengonfigurasi Bunny Fonts untuk `Instrument Sans`.

### 2. Bug Navigasi, Navbar & Sidebar yang Terverifikasi

| Lokasi File & Baris | Masalah Ditemukan | Dampak |
|---|---|---|
| `resources/views/components/navbar.blade.php:25-29` | Memeriksa `$user->role === 'admin'` dan `$user->role === 'vendor' \| $user->account_type === 'vendor'`. | **Bug:** Nilai aktual di DB adalah `'Super Administrator'`, `'Tenant Administrator'`, `'Vendor Staff'`. Tombol Dashboard di navbar publik mengarahkan Admin & Vendor ke `/dashboard` (Driver) bukan portal masing-masing. |
| `resources/views/components/auth-navbar.blade.php:72` | `@if($unreadNotifCount > 0 || true)` | **Bug:** Titik merah notifikasi belum dibaca selalu tampil meskipun unread count = 0. |
| `resources/views/components/auth-navbar.blade.php:14, 94-95, 125-126` | Fallback hardcoded `'Prabu'` dan `'prabu@example.com'`. | Inkonsisten dengan identitas user atau fallback lainnya (`Alex`). |
| `resources/views/components/auth-navbar.blade.php:41` | Link `Find Parking` mengarah ke `/search`, bukan `/app/search`. | Driver keluar dari shell `<x-layouts.app>` saat klik Find Parking. |
| `resources/views/components/layouts/vendor.blade.php:41-44, 299-300, 338-343` | Hardcoded `'PT Parkir Cipta Nusantara'`, `'3 Facilities Active'`, `'BS'`, `'Budi Santoso'`, `'Operations Lead'`. | Semua vendor yang login menampilkan profil Budi Santoso & PT Parkir Cipta Nusantara. |
| `resources/views/components/layouts/vendor.blade.php:216` | Menu `Subscription` mengarah ke `/vendor/dashboard?notice=subscription_planned`; menu ini tidak ada di mobile drawer (L384–408). | Halaman Subscription Vendor belum ada; navigasi desktop & mobile tidak sinkron. |
| `resources/views/components/layouts/admin.blade.php:393-398` | Hardcoded `'SA'`, `'Super Admin'`, `'ID-JKT-DC1'`, `'Latency: 82ms'`, `'99.98% SLA'`. | Tidak menampilkan nama user admin aktual maupun telemetri nyata. |
| `resources/views/components/layouts/admin.blade.php:76..318` | Badge `P37` s.d. `P53` (nomor halaman pengembangan) tampil permanen di sidebar UI. | Artefak development masih terekspos di UI. |
| `resources/views/components/layouts/admin.blade.php:433` | Mobile drawer memberi class aktif `bg-indigo-600 text-white font-bold` secara permanen ke `National Dashboard` tanpa kondisi `$activeNav === 'dashboard'`. | Di mobile, `National Dashboard` selalu tersorot ganda bersama halaman aktif lainnya. |
| `layouts/app.blade.php:5`, `vendor.blade.php:6`, `admin.blade.php:6` | `<meta name="viewport" ... maximum-scale=1.0, user-scalable=no">` | Melanggar aksesibilitas WCAG (mencegah pinch-to-zoom di perangkat mobile). |
| Seluruh layout & views | `<html lang="en">` (`app`, `vendor`) vs `<html lang="id">` (`admin`), teks UI bercampur Inggris dan Indonesia. | Pengalaman bahasa belum terstandarisasi. |

### 3. Evaluasi States, Form Validation & Data Dummy di Views

- **Empty States**: Sudah banyak diimplementasikan dengan baik pada portal Vendor/Admin serta `history.blade.php` (`?empty=1`), `notifications.blade.php`, `vehicles.blade.php`, `dashboard.blade.php` (`?active=0`), `active-parking.blade.php` (`?active=0`), `reservations.blade.php` (`?supported=0`).
- **Loading States**: Hanya tersedia pada tombol submit tertentu (`auth.blade.php` spinner login/register/forgot/verify, `payment.blade.php` polling QRIS). Sebagian besar form CRUD di Vendor/Admin melakukan full-page POST submit tanpa loading state global atau skeleton loader.
- **Error States**: Form autentikasi dan profil menampilkan error per-field; `history.blade.php` dan beberapa form filter tidak memiliki CSRF pada GET form (wajar untuk GET), namun aksi reservasi di `reservations.blade.php:483` masih memakai `alert(...)` browser bawaan dan tidak menyimpan apa pun ke backend.
- **OpenStreetMap & Leaflet**:
  - `resources/views/components/parking-discovery.blade.php` (L4–5, L458, L548): Menggunakan Leaflet `1.9.4` dari `unpkg.com` dengan tile OpenStreetMap (`tile.openstreetmap.org`) dan array lokasi hardcoded `Mall XYZ`, `Grand Indonesia`, dll.
  - `resources/views/admin/map.blade.php` (L5): Menggunakan Leaflet `1.9.4` dari `unpkg.com` dengan tile CartoDB Voyager dan data lokasi dari `AdminService` cache.
  - `resources/views/vendor/map.blade.php` & `parking-map.blade.php`: Menggunakan grid slot HTML/CSS custom (bukan Leaflet).

---

## F. Test Suite & Observability Status

- Terdapat 5 file Feature test fungsional di `tests/Feature/`: `AuthenticationTest.php` (12 test), `GoogleOAuthTest.php` (13 test), `ApiLoginTest.php` (9 test), `ApiVehicleCrudTest.php` (14 test), `ProfileTest.php` (8 test), ditambah `ExampleTest.php` dan `Unit/ExampleTest.php`.
- **Catatan Eksekusi Audit:**
  - Ketika dicoba menjalankan `php artisan test` / `phpunit` di dalam sandbox audit, muncul kegagalan `Cannot open bootstrap script "C:\laragon\www\parkir_web\vendor/autoload.php"` dan `php artisan migrate:status` gagal terhubung ke MySQL `127.0.0.1:3306` (`SQLSTATE[HY000] [2002]`). Oleh karena itu, status kelulusan test suite tidak diklaim lulus dalam laporan ini dan wajib diverifikasi pada environment Laragon lokal saat Phase 2 dimulai.
  - Seluruh cakupan test saat ini hanya menguji modul **Auth, Google OAuth, Profile, dan API V1 Vehicles**; belum ada satu pun test untuk **Vendor Portal**, **Admin Portal**, **Multi-Tenant Isolation**, **Payment**, **Parking Session**, maupun **IoT**.

---

## G. Consolidated Issue Register (Temuan Prioritas)

| ID | Severity | Lokasi File & Baris | Deskripsi Masalah | Rekomendasi Perbaikan |
|---|---|---|---|---|
| AUD-01 | **Critical** | `app/Services/VendorService.php:12-87` & `VendorController.php` | Seluruh data vendor disimpan dalam 17 key Cache statis `*_vdr_jkt_01` tanpa filter `vendor_id` user. | Pindahkan ke MySQL dengan kolom `vendor_id` + Eloquent Global Scope & Policy. |
| AUD-02 | **Critical** | `app/Services/ProfileService.php:248, 279` | Hardcoded password backdoor untuk `alex.driver@nusapark.id` dan penyimpanan `custom_password_plain` di fallback cache. | Hapus backdoor dan fallback demo plaintext password di Phase 2. |
| AUD-03 | **Critical** | `app/Services/VehicleService.php:284`, `NotificationService.php:12` | Key cache global `user_vehicles_alex` & `user_notifications_alex` dipakai untuk semua driver yang login; Web `/vehicles` tidak sinkron dengan tabel `vehicles`. | Hapus cache mock; hubungkan `VehicleController` ke model `Vehicle` milik `Auth::user()` dan `Notification` per-user di DB. |
| AUD-04 | **Critical** | `app/Http/Controllers/PaymentController.php:161` & `routes/web.php:103` | `POST /payment/simulate` dapat dipanggil driver untuk menandai transaksi lunas tanpa validasi dan tanpa guard environment. | Batasi hanya pada `app()->environment(['local', 'testing'])` atau role internal + validasi ketat. |
| AUD-05 | **High** | `app/Http/Controllers/Api/AuthController.php:204-213` & `.env` | Token API hanya disimpan di file cache (`CACHE_STORE=file`) selama 30 hari tanpa tabel DB, rotasi, atau enforcement ability. | Pasang dan aktifkan `laravel/sanctum` (`personal_access_tokens`) dengan token abilities & expiry. |
| AUD-06 | **High** | `database/migrations/2026_10_24_000001_*.php` | Migration duplikat atas kolom yang sudah ada di `0001_01_01_000000_create_users_table.php`. | Konsolidasikan/amankan migration sebelum ekspansi skema Phase 2. |
| AUD-07 | **High** | `routes/web.php:122, 143-384` | 37 endpoint JSON `/api/*` berada di `routes/web.php` (session+CSRF) bukan di `routes/api.php` (stateless API V1). | Migrasikan ke `/api/v1/*` dengan `auth:sanctum` dan pertahankan wrapper web bila masih dipakai Blade. |
| AUD-08 | **High** | `VendorController.php` (2.979L), `AdminController.php` (3.590L), `VendorService.php` (10.421L), `AdminService.php` (14.298L) | God Controllers dan God Services yang sangat sulit dipelihara dan diuji. | Pecah ke modul domain (Controllers, FormRequests, Policies, Services/Actions terpisah per modul). |
| AUD-09 | **High** | `routes/web.php:54` & semua layout | Logout menggunakan `GET /logout` tanpa proteksi CSRF. | Ubah seluruh tombol Sign Out menjadi form `POST /logout` dengan `@csrf`. |
| AUD-10 | **Medium** | `VendorController.php` (10 method), `AdminController.php` (8 method) | Endpoint mutating (`destroy*`, `resolveSession`, `reconcileTransaction`, `resetUserPassword`, `pingIotDevice`, `rotateApiClientSecret`, dll.) belum memiliki validasi input. | Wajibkan FormRequest / `$request->validate()` di setiap endpoint mutasi. |
| AUD-11 | **Medium** | `navbar.blade.php:25-29`, `auth-navbar.blade.php:72`, `vendor.blade.php:41,216`, `admin.blade.php:76,433` | Bug role redirect navbar, badge notifikasi `\|\| true`, profil sidebar hardcoded, mobile highlight admin bug, link Find Parking keluar shell. | Perbaiki template komponen secara terarah tanpa mengubah identitas visual. |
| AUD-12 | **Medium** | `GoogleAuthController.php:158-198` | Auto-linking Google OAuth berdasar email berlaku juga untuk Super Admin dan Vendor tanpa konfirmasi ekstra. | Terapkan kebijakan khusus (mis. wajib verified MFA / explicit linking dari profil) untuk akun privileged. |
| AUD-13 | **Medium** | `config/cors.php` (absent), `.env` (`APP_DEBUG=true`, `QUEUE_CONNECTION=sync`) | Belum ada konfigurasi CORS terstruktur dan queue berjalan sinkron. | Tambahkan `config/cors.php`, siapkan Redis/Database queue worker, dan hardening header keamanan. |
| AUD-14 | **Low** | Root directory (`extract.php`, `setup.ps1`, `install_boost.ps1`, `README.md`) & `app/Models/User.php` | File skrip sisa di root, `README.md` berformat HTML, duplikasi `#[Fillable]` + `$fillable` di `User.php`. | Bersihkan artefak root dan rapikan model setelah dokumentasi disetujui. |

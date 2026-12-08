# NUSAPARK — DEVELOPMENT ROADMAP (PHASE 2 – PHASE 9)

> **Urutan Pengerjaan Bertahap Beserta Dependensi, Deliverables, dan Kriteria Verifikasi dari Kondisi Audit Saat Ini Menuju Platform Penuh.**

---

## 1. Peta Dependensi Antar Phase

```mermaid
flowchart LR
    P1["Phase 1 (Selesai)<br/>Full Audit & Architecture Docs"]
    P2["Phase 2<br/>Security Remediation, Auth/RBAC<br/>& Core Database Foundation"]
    P3["Phase 3<br/>Multi-Tenant Core & Driver Portal<br/>Database Integration"]
    P4["Phase 4<br/>Vendor Portal Modularization<br/>& Multi-Tenant DB Migration"]
    P5["Phase 5<br/>Super Admin Modularization<br/>& Cross-Tenant DB Migration"]
    P6["Phase 6<br/>Unified REST API V1 &<br/>Real-Time Layer (Reverb + Queue)"]
    P7["Phase 7<br/>IoT Communication Layer &<br/>Hardware Firmware Integration"]
    P8["Phase 8<br/>Desktop Local Gateway (MikroTik)<br/>& Flutter Mobile App"]
    P9["Phase 9<br/>Production Hardening, Security/Load<br/>Testing & Rollout"]

    P1 --> P2
    P2 --> P3
    P2 --> P4
    P3 --> P4
    P4 --> P5
    P3 --> P6
    P4 --> P6
    P5 --> P6
    P6 --> P7
    P6 --> P8
    P7 --> P8
    P7 --> P9
    P8 --> P9
```

---

## 2. Rincian Setiap Phase

### Phase 2 — Security Quick-Fixes, Auth Hardening & Core Database Foundation
- **Prasyarat**: Phase 1 disetujui.
- **Tujuan**: Menutup seluruh kerentanan kritis dari hasil audit, menstabilkan autentikasi & RBAC, memperbaiki bug layout/navbar, serta membangun skema database dasar.
- **Ruang Lingkup**:
  1. **Security Remediation**:
     - Hapus password backdoor (`ProfileService.php:248`) dan plaintext fallback (`ProfileService.php:279`).
     - Lindungi `POST /payment/simulate` dengan guard environment `local/testing`.
     - Ubah logout menjadi `POST /logout` + `@csrf` di semua layout; hapus method `GET` dari `/logout`.
     - Tambah `config/cors.php` dan middleware security headers.
  2. **Auth & RBAC**:
     - Pasang `laravel/sanctum`; migrasikan `Api\AuthController` dan `AuthenticateApiToken` ke `personal_access_tokens` dengan abilities & expiry.
     - Buat tabel `roles`, `permissions`, `role_permission`, `user_roles` serta seeder role resmi NusaPark.
     - Implementasikan `TenantContext`, trait `BelongsToVendor`, dan `VendorScope`.
  3. **Core Database Migrations & Models**:
     - Buat migration untuk `vendors`, `vendor_staff`, `locations`, `parking_areas`, `parking_slots`, `tariff_rules`, `gates`, `iot_devices`, `anpr_events`, `device_logs`, `gate_commands`, `parking_sessions`, `reservations`, `transactions`, `payments`, `notifications`, `subscription_plans`, `vendor_subscriptions`, `billing_invoices`, `billing_payments`, `api_clients`, `api_request_logs`, `audit_logs`, `alerts`, `incidents`, `platform_settings`, `local_gateways`, `mikrotik_routers`, `external_systems`.
     - Evolusikan `users` (`primary_vendor_id`, `notification_preferences`, `deleted_at`) dan `vehicles` (`plate_normalized`, `deleted_at`).
     - Konsolidasikan inkonsistensi `vendor_id` (`vnd-01` vs `vdr_jkt_01`).
  4. **Frontend Layout Fixes (Tanpa Redesign)**:
     - Perbaiki `navbar.blade.php:25-29` agar memanggil `$user->dashboardRoute()`.
     - Perbaiki `auth-navbar.blade.php:72` (`|| true`), fallback nama, dan link `/app/search`.
     - Perbaiki `layouts/admin.blade.php:433` mobile active highlight dan sinkronkan header user aktual pada `vendor.blade.php` & `admin.blade.php`.
- **Kriteria Selesai (Exit Criteria)**:
  - Seluruh migration berjalan bersih di MySQL (`smart_parkir`) pada `migrate:fresh --seed`.
  - Seluruh test existing + test baru Sanctum, RBAC, dan isolasi tenant dasar lulus 100%.

---

### Phase 3 — Driver Portal, Public Discovery & Payment Gateway Integration
- **Prasyarat**: Phase 2 selesai.
- **Tujuan**: Menghilangkan seluruh data mock pada permukaan Public dan Driver Portal serta menyatukan split-brain `/vehicles`.
- **Ruang Lingkup**:
  - **Unifikasi Vehicles**: Hubungkan `VehicleController` (Web `/vehicles`) langsung ke tabel `vehicles` (menghapus `user_vehicles_alex` cache).
  - **Public & Driver Discovery (OpenStreetMap)**: Hubungkan `/`, `/search`, `/app/search`, `/locations`, `/location-detail` ke tabel `locations`, `parking_areas`, `parking_slots`, dan `tariff_rules` (proyeksi publik lintas vendor).
  - **Driver Operations**:
    - `/dashboard` & `/active-parking` membaca `parking_sessions` aktif milik user.
    - `/parking-map` membaca status slot live per lokasi/area.
    - `/reservations` terhubung ke tabel `reservations` + pembuatan transaksi & pembatalan nyata.
    - `/payment` terhubung ke `transactions` & `payments` dengan `PaymentGatewayInterface` (QRIS adapter + simulator lokal terproteksi).
    - `/history` & `/history/receipt/{id}` membaca `parking_sessions` + `transactions` milik user.
    - `/notifications` membaca tabel `notifications` milik `Auth::id()` (menghapus `user_notifications_alex`).
    - `/profile` menyimpan `national_id_number` dan `notification_preferences` ke DB `users`.
    - Implementasikan alur nyata `POST /forgot-password`, reset token, dan verifikasi akun di `auth.blade.php`.
- **Kriteria Selesai**:
  - Tidak ada lagi cache key `*_alex` maupun array lokasi hardcoded di halaman Driver/Public.
  - Feature test end-to-end Driver (register -> tambah kendaraan -> reservasi -> bayar -> history -> notifikasi) lulus seluruhnya.

---

### Phase 4 — Vendor Portal Modularization & Multi-Tenant Database Migration
- **Prasyarat**: Phase 2 & Phase 3 selesai.
- **Tujuan**: Membongkar *God Controller/Service* Vendor (`2.979` + `10.421` baris) menjadi modul domain terisolasi tenant.
- **Ruang Lingkup**:
  - Pecah `VendorController` menjadi controller per domain (`Vendor\DashboardController`, `LocationController`, `AreaController`, `SlotController`, `GateController`, `AnprController`, `IotDeviceController`, `SessionController`, `TransactionController`, `RevenueController`, `ReportController`, `StaffController`, `SubscriptionController`, `BillingController`, `NotificationController`, `SettingsController`).
  - Terapkan FormRequest validation & Model Policy pada seluruh endpoint (termasuk 10 method mutasi yang sebelumnya tanpa validasi).
  - Migrasikan seluruh 17 key cache `*_vdr_jkt_01` ke query database yang otomatis di-scope oleh `VendorScope`.
  - Hubungkan `/vendor/staff` ke tabel `vendor_staff` + undangan user `users` sehingga staf yang dibuat benar-benar bisa login sesuai role-nya.
  - Implementasikan halaman `/vendor/subscription` (yang sebelumnya placeholder `?notice=subscription_planned`) dan perbarui link mobile drawer di `layouts/vendor.blade.php`.
- **Kriteria Selesai**:
  - **Cross-Tenant Isolation Test**: Vendor A dan Vendor B dibuat di test DB; seluruh operasi CRUD/view/export Vendor A terbukti 100% terisolasi dari Vendor B (`404`/`403`).

---

### Phase 5 — Super Admin Portal Modularization & Cross-Tenant Observability
- **Prasyarat**: Phase 4 selesai.
- **Tujuan**: Membongkar *God Controller/Service* Admin (`3.590` + `14.298` baris) dan menghubungkan seluruh 17 modul Super Admin ke database nyata.
- **Ruang Lingkup**:
  - Pecah `AdminController` & `AdminService` ke controller/service domain di `app/Http/Controllers/Web/Admin/*`.
  - Hubungkan `tenants`, `locations`, `users`, `iot`, `transactions`, `revenue`, `subscriptions`, `billing`, `alerts`, `incidents`, `api-management`, `audit-logs`, `roles-permissions`, `platform-settings` ke tabel database.
  - Hubungkan `Admin\MapController` (Indonesia Map Leaflet) ke query agregat `locations` lintas vendor.
  - Hubungkan `Admin\SystemHealthController` ke metrik nyata DB, Redis, Queue depth, Reverb, dan status perangkat IoT.
  - Wajibkan `audit_logs` pada seluruh aksi administratif (suspensi tenant/user, reset password, rotasi secret API client, perubahan RBAC, perubahan platform settings).
- **Kriteria Selesai**:
  - Tidak ada lagi `AdminService` cache mock; seluruh aksi Admin berdampak langsung ke state database & tercatat di `audit_logs`.

---

### Phase 6 — Centralized REST API V1 & Real-Time Layer
- **Prasyarat**: Phase 3, 4, 5 selesai.
- **Tujuan**: Menyatukan seluruh endpoint API untuk Web AJAX, Desktop, dan Flutter di bawah `/api/v1/*` serta mengaktifkan real-time event streaming.
- **Ruang Lingkup**:
  - Migrasikan 37 route `/api/*` dari `routes/web.php` ke `routes/api.php` (`/api/v1/*`) dengan `auth:sanctum` & `ResolveTenantContext`.
  - Lengkapi endpoint `/api/v1/driver/*`, `/api/v1/vendor/*`, `/api/v1/admin/*`, `/api/v1/ops/*`, `/api/v1/gateway/*`, `/api/v1/iot/*`.
  - Pasang & konfigurasi **Laravel Reverb** + **Redis Queue**; definisikan Domain Events (`GateStateChanged`, `VehicleDetected`, `SlotOccupancyChanged`, `PaymentSettled`, `DeviceAlertTriggered`).
  - Terbitkan dokumentasi **OpenAPI 3.1 / Swagger** (mis. via `dedoc/scramble` atau `l5-swagger`) sebagai kontrak resmi tim Flutter & Desktop.
- **Kriteria Selesai**:
  - Kontrak API V1 tervalidasi oleh automated API test suite + OpenAPI spec bebas error.

---

### Phase 7 — IoT Communication Layer & Hardware Integration
- **Prasyarat**: Phase 6 selesai.
- **Tujuan**: Membangun jembatan MQTT + REST Edge dan mengintegrasikan keempat perangkat keras di lapangan.
- **Ruang Lingkup**:
  - Deploy & konfigurasi MQTT Broker (Mosquitto/EMQX dengan TLS + ACL multi-tenant).
  - Bangun Laravel MQTT Bridge/Worker untuk konsumsi topic `status`, `telemetry`, `events`, `ack` serta publikasi topic `commands` bertanda tangan HMAC.
  - Implementasi pipeline **ESP32-S3 CAM OV5640**: upload snapshot `/api/v1/iot/detections`, integrasi layanan ANPR/OCR, pembacaan QR keluar (`/api/v1/iot/exit/verify-qr`).
  - Implementasi kontrol **Servo SG90** & **LCD ST7789** (render QRIS dinamis saat keluar) + interlock **Magnetic Sensor** (`vehicle_passed`).
  - Uji bench hardware end-to-end: Entry ANPR -> Open Servo -> Magnetic Clear -> Close Servo -> Exit QR -> LCD QRIS -> Webhook Paid -> Open Servo -> Magnetic Clear.
- **Kriteria Selesai**:
  - Latensi perintah buka palang < 500ms di LAN/MQTT; interlock magnetic sensor mencegah penutupan saat kendaraan masih berada di bawah palang.

---

### Phase 8 — Desktop Application & Flutter Mobile Application Integration
- **Prasyarat**: Phase 6 & Phase 7 selesai.
- **Tujuan**: Menghubungkan aplikasi Desktop (Gateway + MikroTik + External Systems) dan Flutter Mobile App ke backend terpusat.
- **Ruang Lingkup**:
  - **Desktop Application**:
    - Autentikasi token gateway/admin ke `/api/v1/auth/login` & `/api/v1/gateway/*`.
    - Modul manajemen **MikroTik RouterOS** (monitoring interface, WireGuard, VLAN IoT, sinkronisasi config ke backend).
    - Local MQTT broker & SQLite offline buffer + `POST /api/v1/gateway/sync` idempoten.
    - Modul External Parking System Adapter + System Logs & API Monitoring viewer.
  - **Flutter Mobile Application**:
    - Login terpusat (`/api/v1/auth/login`) + FCM push token registration.
    - Real-time monitoring (Laravel Reverb WebSocket + REST fallback): status ESP32-S3, status gate, status magnetic sensor, feed deteksi kendaraan/ANPR.
    - Kontrol palang terotorisasi (`POST /api/v1/ops/gates/{code}/open|close`) dengan input alasan & verifikasi RBAC.
- **Kriteria Selesai**:
  - Uji simulasi offline Desktop Gateway berhasil melakukan store-and-forward tanpa duplikasi data.
  - Flutter App menampilkan telemetry gate & hasil ANPR secara live serta mampu membuka palang hanya jika user memiliki permission yang sah.

---

### Phase 9 — Production Hardening, Testing & Rollout
- **Prasyarat**: Phase 7 & Phase 8 selesai.
- **Tujuan**: Kesiapan produksi skala multi-vendor.
- **Ruang Lingkup**:
  - Security penetration test (IDOR, cross-tenant isolation, MQTT ACL bypass, replay attack pada gate command, webhook spoofing).
  - Load testing API, Reverb WebSocket, dan MQTT broker (simulasi puluhan lokasi & ribuan sesi aktif bersamaan).
  - Setup CI/CD, automated backup MySQL + object storage, log rotation/retention untuk `device_logs` & `api_request_logs`, serta monitoring alerting produksi.
  - Pilot deployment pada 1 lokasi/vendor awal sebelum onboarding multi-vendor penuh.

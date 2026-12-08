# NUSAPARK — DATABASE IMPLEMENTATION & MULTI-TENANT GUIDE (PHASE 2)

> **Dokumentasi Teknis Implementasi Phase 2: Daftar Tabel Aktual, Migration, Relasi, Mekanisme Multi-Tenancy, Keamanan, Prosedur Migration/Rollback, dan Pekerjaan Tertunda untuk Phase 3.**

---

## 1. Daftar Tabel Aktual

### Tabel Infrastruktur Laravel (Eksisting)
1. `users` *(ditambah kolom `primary_vendor_id`, `national_id_number`, `notification_preferences`, `deleted_at`)*
2. `password_reset_tokens`
3. `sessions`
4. `cache`
5. `cache_locks`
6. `jobs`
7. `job_batches`
8. `failed_jobs`
9. `vehicles` *(ditambah kolom `plate_normalized`, `deleted_at`)*

### Tabel Domain NusaPark (Baru — Phase 2)
- **Core, RBAC & Tenancy**: `vendors`, `roles`, `permissions`, `role_permission`, `role_user`, `vendor_user`
- **Parking Infrastructure**: `locations`, `parking_areas`, `parking_gates`, `parking_slots`, `parking_rates`
- **Parking Operations**: `reservations`, `parking_sessions`, `parking_tickets`
- **Subscriptions & Billing**: `subscription_plans`, `subscriptions`, `payment_methods`, `transactions`, `payments`, `invoices`, `vendor_billing`
- **IoT Management**: `device_types`, `iot_devices`, `device_credentials`, `device_logs`, `device_telemetry`, `gate_commands`, `gate_events`
- **System & External Integrations**: `notifications`, `audit_logs`, `external_integrations`, `integration_logs`

**Total Tabel Aktual**: 9 tabel eksisting + 32 tabel baru = **41 tabel**.

---

## 2. Daftar Lengkap Migration

### Migration Eksisting (Tidak Diubah)
1. `database/migrations/0001_01_01_000000_create_users_table.php`
2. `database/migrations/0001_01_01_000001_create_cache_table.php`
3. `database/migrations/0001_01_01_000002_create_jobs_table.php`
4. `database/migrations/2026_10_24_000001_add_auth_and_role_fields_to_users_table.php`
5. `database/migrations/2026_11_08_000001_add_google_id_to_users_table.php`
6. `database/migrations/2026_11_12_000001_create_vehicles_table.php`

### Migration Phase 2 (Bertahap & Non-Destruktif)
7. `database/migrations/2026_12_08_000001_create_core_rbac_and_vendors_tables.php`
8. `database/migrations/2026_12_08_000002_create_locations_and_parking_infrastructure_tables.php`
9. `database/migrations/2026_12_08_000003_create_parking_operations_tables.php`
10. `database/migrations/2026_12_08_000004_create_subscriptions_tables.php`
11. `database/migrations/2026_12_08_000005_create_transactions_payments_and_invoices_tables.php`
12. `database/migrations/2026_12_08_000006_create_iot_management_tables.php`
13. `database/migrations/2026_12_08_000007_create_system_management_and_integrations_tables.php`

---

## 3. Eloquent Models, Enums & Relasi

### Enums (`app/Enums/`)
- `ParkingSessionStatus`, `TransactionStatus`, `PaymentStatus`, `ReservationStatus`, `DeviceConnectionStatus`, `DeviceOperationalStatus`, `GateCommandStatus`.

### Models (`app/Models/`)
- **Core**: `User`, `Vendor`, `Role`, `Permission`, `Vehicle`
- **Infrastructure**: `Location`, `ParkingArea`, `ParkingSlot`, `ParkingGate`, `ParkingRate`
- **Operations**: `ParkingSession`, `ParkingTicket`, `Reservation`
- **Finance**: `PaymentMethod`, `Transaction`, `Payment`, `Invoice`, `VendorBilling`, `SubscriptionPlan`, `Subscription`
- **IoT**: `DeviceType`, `IoTDevice`, `DeviceCredential`, `DeviceLog`, `DeviceTelemetry`, `GateCommand`, `GateEvent`
- **System**: `Notification`, `AuditLog`, `ExternalIntegration`, `IntegrationLog`

---

## 4. Arsitektur Multi-Tenancy

Fondasi isolasi multi-tenant dibangun dengan 5 komponen backend yang bekerja bersama:

1. **`App\Support\Tenancy\TenantContext`** (scoped container singleton di `AppServiceProvider`):
   Menyimpan `vendor_id` aktif, objek `Vendor`, aktor `User`, dan status `bypassed` untuk Global Super Admin.
2. **`App\Models\Scopes\VendorScope` + `App\Models\Concerns\BelongsToVendor`**:
   Seluruh model operasional milik vendor (`Location`, `ParkingArea`, `ParkingSlot`, `ParkingGate`, `ParkingRate`, `ParkingSession`, `ParkingTicket`, `Reservation`, `Transaction`, `Payment`, `Invoice`, `VendorBilling`, `IoTDevice`, `DeviceCredential`, `DeviceLog`, `DeviceTelemetry`, `GateCommand`, `GateEvent`, `Subscription`, `Notification`, `AuditLog`, `ExternalIntegration`, `IntegrationLog`) otomatis memfilter query dengan `WHERE vendor_id = ?` apabila `TenantContext` aktif, serta mengisi `vendor_id` otomatis saat `creating`.
3. **`App\Http\Middleware\ResolveTenantContext`** (alias `'tenant'` di `bootstrap/app.php`):
   - **Global Super Admin**: Mengaktifkan bypass global kecuali jika filter `vendor_id` tertentu diminta secara eksplisit.
   - **Vendor / Staff**: Menentukan `vendor_id` dari otorisasi user (`primary_vendor_id` / `vendor_user`). Jika header `X-Vendor-Id` atau payload `vendor_id` tidak sesuai dengan hak user, middleware langsung mengembalikan **403 Forbidden**.
   - **Driver**: Berjalan tanpa kunci tenant (`vendor_id = null`) sehingga dapat parkir lintas vendor, tetapi langsung ditolak (`403`) jika mencoba mengirim `X-Vendor-Id`.
4. **`App\Services\Tenancy\TenantGuardService`**:
   Service backend untuk memverifikasi `resolveAuthorizedVendorId()`, `assertUserCanAccessVendor()`, dan `assertResourceBelongsToVendor()`.
5. **Authorization Policies (`app/Policies/`)**:
   `VendorPolicy`, `LocationPolicy`, `ParkingSessionPolicy`, `TransactionPolicy`, `ReservationPolicy`, `IoTDevicePolicy`, `ParkingGatePolicy`, dan `VehiclePolicy` terdaftar di `AppServiceProvider::boot()`.
   - Vendor A ditolak pada seluruh resource Vendor B.
   - Global Super Admin diizinkan di seluruh vendor (`before()`).
   - Driver hanya diizinkan melihat lokasi publik (`status = operational`) dan data miliknya sendiri (`user_id`), serta ditolak pada seluruh manajemen vendor, IoT, dan kontrol gate.

---

## 5. Penjelasan Security yang Diimplementasikan

- **Anti-Tampering `vendor_id`**: Middleware & `TenantGuardService` menolak spoofing header `X-Vendor-Id` maupun manipulasi parameter `vendor_id`.
- **Tarif Historis Imutabel**: `ParkingSession::captureRateSnapshot(ParkingRate $rate)` menyimpan `rate_snapshot_json` saat sesi dibuat, sehingga perubahan tarif vendor tidak memengaruhi transaksi yang sedang/sudah berjalan.
- **Pembayaran Terverifikasi Server/Webhook & Idempotency**:
  - `payments.idempotency_key` dan `transactions.idempotency_key` dijaga oleh unique constraint database.
  - `Payment::rejectUntrustedClientSettlement()` menolak pelunasan sepihak dari frontend.
  - `Payment::markSettledFromWebhook()` melakukan `lockForUpdate()` dalam `DB::transaction()` untuk memverifikasi webhook dan melunasi `Payment` + `Transaction` secara idempoten.
- **Keamanan Kredensial Perangkat IoT**:
  - `DeviceCredential::issueForDevice()` menghasilkan secret acak dan hanya menyimpan hash `SHA-256` pada `secret_hash` (disembunyikan via `$hidden`), lalu diverifikasi secara *timing-safe* dengan `hash_equals()` di `verifySecret()`.
- **Pemisahan Status Perangkat IoT**: `connection_status` (`online/offline/degraded/unknown`) dipisahkan tegas dari `operational_status` (`active/inactive/maintenance/fault/decommissioned`).
- **RBAC Tunggal**: Menggunakan `roles`, `permissions`, `role_permission`, `role_user`, dan `vendor_user` yang terintegrasi langsung ke `User::hasRole()`, `User::hasPermission()`, `User::isSuperAdmin()`, `User::isVendor()`, `User::isDriver()` tanpa sistem permission ganda.

---

## 6. Cara Menjalankan Migration (Development & Test)

### A. Lingkungan Test (SQLite In-Memory — Otomatis via PHPUnit)
```powershell
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --testdox
```

### B. Lingkungan Development Lokal (Laragon MySQL)
1. Pastikan service MySQL di Laragon berjalan dan database `smart_parkir` sudah dibuat.
2. Cek status migration terlebih dahulu:
   ```powershell
   php artisan migrate:status
   ```
3. Jalankan migration Phase 2 (hanya menambah tabel/kolom baru secara aman):
   ```powershell
   php artisan migrate
   ```
4. Jalankan seeder referensi RBAC, Device Types, Payment Methods, Subscription Plans, dan Tenant Demo:
   ```powershell
   php artisan db:seed --class=RbacSeeder
   php artisan db:seed --class=DeviceTypeSeeder
   php artisan db:seed --class=PaymentMethodSeeder
   php artisan db:seed --class=SubscriptionPlanSeeder
   php artisan db:seed --class=CoreTenantSeeder
   ```

---

## 7. Cara Menjalankan Rollback dengan Aman

1. **Backup Database Sebelum Rollback (Wajib jika sudah ada data)**:
   ```powershell
   mysqldump -u root smart_parkir > backup_pre_rollback.sql
   ```
2. **Rollback Terbatas Hanya 7 Migration Phase 2** (tidak menyentuh tabel `users` dan `vehicles` awal):
   ```powershell
   php artisan migrate:rollback --step=7
   ```
3. **Verifikasi**: Seluruh migration Phase 2 me-`drop` tabel baru dan kolom tambahan secara aman, sementara tabel `users` dan `vehicles` tetap utuh. Telah diuji otomatis pada `DatabaseSchemaAndRelationsTest::test_phase2_migrations_can_rollback_safely_and_remigrate`.
4. **Dilarang**: Menjalankan `migrate:fresh` atau `migrate:reset` pada database yang sudah berisi data pengguna atau transaksi nyata.

---

## 8. Daftar Pekerjaan yang Masih Tertunda (Untuk Phase 3+)

1. **Migrasi Controller & Service Lama dari Cache Mock ke Database**:
   - `VehicleController` / `VehicleService` (masih memakai `user_vehicles_alex` cache — akan disatukan ke tabel `vehicles` di Phase 3).
   - `PaymentController` / `PaymentService`, `HistoryController` / `HistoryService`, `NotificationController` / `NotificationService`, `reservations.blade.php`, dan public locations (Phase 3).
   - `VendorController` / `VendorService` (17 key `*_vdr_jkt_01`) -> modular domain controllers + `tenant` middleware (Phase 4).
   - `AdminController` / `AdminService` (16 modul cache) -> modular domain controllers (Phase 5).
2. **Remediasi Keamanan Lanjutan**:
   - Hapus password backdoor & plaintext fallback di `ProfileService.php:248, 279`.
   - Guard `POST /payment/simulate` agar hanya berjalan di `local/testing`.
   - Ubah `/logout` menjadi `POST`-only dengan `@csrf`.
   - Pasang `laravel/sanctum` untuk menggantikan cache token API di `Api\AuthController`.
3. **Integrasi Real-Time & IoT**:
   - Laravel Reverb WebSocket, Redis Queue, MQTT Broker Bridge, Desktop Local Gateway, dan Flutter Mobile App (Phase 6–8).

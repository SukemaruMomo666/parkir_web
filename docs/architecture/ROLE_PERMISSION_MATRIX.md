# NUSAPARK — ROLE & PERMISSION MATRIX

> **Daftar Resmi 8 Role, 35 Permission Granular, Pemetaan Role Legacy, dan Penegakan Policy/Middleware (`App\Support\Auth\RoleRegistry`).**

---

## 1. Daftar Role Sistem (8 Role Kanonik)

| Scope | Slug Kanonik | Nama | Deskripsi |
|---|---|---|---|
| **Platform** | `super_admin` | Super Admin | Otoritas penuh lintas seluruh vendor & konfigurasi platform. |
| **Platform** | `admin_support` | Admin Support | Dukungan operasional platform: manajemen user, subscription, billing, audit logs. |
| **Platform** | `technical_admin` | Technical Admin | Administrasi teknis platform: semua lokasi, IoT nasional, API management, kontrol gate diagnostik. |
| **Vendor** | `vendor_owner` | Vendor Owner | Pemilik/administrator penuh dalam satu tenant vendor. |
| **Vendor** | `vendor_manager` | Vendor Manager | Manajer operasional tenant (lokasi, area, slot, gate, tarif, sesi, staf, laporan, IoT). |
| **Vendor** | `parking_operator` | Parking Operator | Operator/teknisi lapangan (slot, sesi parkir, IoT, buka gate — tanpa akses keuangan/pengaturan vendor). |
| **Vendor** | `finance_staff` | Finance Staff | Staf keuangan vendor (transaksi, rekonsiliasi, revenue, laporan — tanpa kontrol gate/IoT/lokasi). |
| **Driver** | `driver` | Driver | Pengguna akhir / pengendara lintas vendor (hanya data pribadi miliknya). |

---

## 2. Matriks Permission Lengkap (35 Permissions)

### A. Platform Permissions (10)
| Permission | `super_admin` | `admin_support` | `technical_admin` | Vendor Roles | `driver` |
|---|:---:|:---:|:---:|:---:|:---:|
| `view_platform_dashboard` | ✅ | ✅ | ✅ | ❌ | ❌ |
| `manage_vendors` | ✅ | ❌ | ❌ | ❌ | ❌ |
| `manage_all_locations` | ✅ | ❌ | ✅ | ❌ | ❌ |
| `manage_all_users` | ✅ | ✅ | ❌ | ❌ | ❌ |
| `manage_platform_iot` | ✅ | ❌ | ✅ | ❌ | ❌ |
| `manage_subscriptions` | ✅ | ✅ | ❌ | ❌ | ❌ |
| `manage_billing` | ✅ | ✅ | ❌ | ❌ | ❌ |
| `manage_platform_settings` | ✅ | ❌ | ❌ | ❌ | ❌ |
| `manage_api` | ✅ | ❌ | ✅ | ❌ | ❌ |
| `view_audit_logs` | ✅ | ✅ | ✅ | ❌ | ❌ |

### B. Vendor Permissions (17)
*(Penegakan selalu dibatasi hanya pada `vendor_id` yang memiliki relasi aktif dengan pengguna)*

| Permission | `super_admin` | `technical_admin` | `vendor_owner` | `vendor_manager` | `parking_operator` | `finance_staff` | `driver` |
|---|:---:|:---:|:---:|:---:|:---:|:---:|:---:|
| `view_vendor_dashboard` | ✅ | ❌ | ✅ | ✅ | ✅ | ✅ | ❌ |
| `manage_vendor_profile` | ✅ | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ |
| `manage_locations` | ✅ | ❌ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `manage_parking_areas` | ✅ | ❌ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `manage_parking_slots` | ✅ | ❌ | ✅ | ✅ | ✅ | ❌ | ❌ |
| `manage_gates` | ✅ | ❌ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `open_gate` | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| `manage_parking_rates` | ✅ | ❌ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `view_parking_sessions` | ✅ | ❌ | ✅ | ✅ | ✅ | ✅ | ❌ |
| `manage_parking_sessions` | ✅ | ❌ | ✅ | ✅ | ✅ | ❌ | ❌ |
| `view_transactions` | ✅ | ❌ | ✅ | ✅ | ❌ | ✅ | ❌ |
| `manage_transactions` | ✅ | ❌ | ✅ | ❌ | ❌ | ✅ | ❌ |
| `view_revenue` | ✅ | ❌ | ✅ | ✅ | ❌ | ✅ | ❌ |
| `view_reports` | ✅ | ❌ | ✅ | ✅ | ❌ | ✅ | ❌ |
| `manage_staff` | ✅ | ❌ | ✅ | ✅ | ❌ | ❌ | ❌ |
| `manage_iot_devices` | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| `manage_vendor_settings` | ✅ | ❌ | ✅ | ❌ | ❌ | ❌ | ❌ |

### C. Driver Permissions (8)
*(Penegakan dibatasi hanya untuk data milik `user_id` sendiri)*

| Permission | `super_admin` | `driver` | Vendor Roles |
|---|:---:|:---:|:---:|
| `manage_own_profile` | ✅ | ✅ | ❌ *(kecuali jika user juga diberi role driver)* |
| `manage_own_vehicles` | ✅ | ✅ | ❌ |
| `search_locations` | ✅ | ✅ | ❌ |
| `create_reservations` | ✅ | ✅ | ❌ |
| `view_own_sessions` | ✅ | ✅ | ❌ |
| `view_own_transactions` | ✅ | ✅ | ❌ |
| `make_payments` | ✅ | ✅ | ❌ |
| `view_own_notifications` | ✅ | ✅ | ❌ |

---

## 3. Pemetaan Role Legacy ke Role Kanonik (`RoleRegistry::LEGACY_ROLE_MAP`)

| Nilai Lama (`users.role` / Phase 2 Slug) | Slug Kanonik Phase 3 |
|---|---|
| `Super Administrator`, `Super Admin`, `super_admin` | `super_admin` |
| `Platform Support`, `platform_support` | `admin_support` |
| `Technical Admin`, `technical_admin` | `technical_admin` |
| `Tenant Administrator`, `tenant_admin`, `vendor_owner` | `vendor_owner` |
| `Operations Manager`, `ops_manager`, `vendor_manager` | `vendor_manager` |
| `Field Attendant`, `Field Technician`, `field_technician`, `parking_operator` | `parking_operator` |
| `Finance Manager`, `finance_manager`, `finance_staff` | `finance_staff` |
| `Registered Driver`, `Corporate Fleet Driver`, `registered_driver`, `driver` | `driver` |

---

## 4. Penegakan di Lapisan Laravel

1. **Single Source of Truth**: Seluruh role dan permission didefinisikan di `App\Support\Auth\RoleRegistry` dan disinkronkan ke tabel `roles`, `permissions`, dan `role_permission` oleh `Database\Seeders\RbacSeeder`.
2. **Evaluasi di Model `User`**: `User::hasPermission($slug, $vendorId)` memblokir akun inactive/suspended, memberi akses penuh ke `super_admin`, serta membaca assignment DB (`role_user` & `vendor_user` aktif) sebelum fallback ke role legacy (hanya jika user belum memiliki baris role DB).
3. **Middleware Route**: `permission:<slug>` (`App\Http\Middleware\RequirePermission`) + `tenant` (`ResolveTenantContext`) + `auth.api` / `auth`.
4. **Policies**: `VendorPolicy`, `LocationPolicy`, `ParkingGatePolicy`, `IoTDevicePolicy`, `ParkingSessionPolicy`, `TransactionPolicy`, `ReservationPolicy`, `VehiclePolicy` — semuanya menolak akun tidak aktif pada `before()` dan memverifikasi kombinasi `belongsToVendor()` + `hasPermission()` + kepemilikan `user_id`.

# NusaPark Core Parking Management Architecture (Phase 4)

Dokumen ini menjelaskan arsitektur manajemen parkir inti NusaPark yang terhubung langsung dengan database relasional serta penegakan isolasi multi-tenant, validasi kapasitas, pencegahan race condition pada slot parkir, riwayat tarif immutable, dan integrasi OpenStreetMap.

---

## 1. Domain Model & Skema Tambahan (`000009`)

Migrasi non-destruktif `database/migrations/2026_12_08_000009_enhance_parking_management_tables.php` menyempurnakan tabel Phase 2 dengan atribut operasional Phase 4:

| Tabel | Atribut Baru / Penting | Invariant Utama |
|---|---|---|
| `locations` | `description`, `postal_code`, `timezone`, `opening_time`, `closing_time`, `operational_days` (JSON), `contact_phone`, `contact_person`, `facility_type`, `zone`, `status_note`, `image_path` | `code` & `slug` unik global; `vendor_id` tidak dapat dimanipulasi vendor; koordinat tervalidasi `lat ∈ [-90, 90]`, `lng ∈ [-180, 180]` berpasangan. |
| `parking_areas` | `description`, `vehicle_category` (`motorcycle\|car\|suv\|truck\|ev`), `gates_assigned`, `capacity`, `floor_label`, `zone_type` | `code` unik dalam `location_id`; total kapasitas seluruh area tidak boleh melebihi `locations.total_capacity` (jika > 0); kapasitas area ≥ jumlah slot aktif. |
| `parking_slots` | `slot_number`, `iot_device_id` (FK `iot_devices`), `is_active`, `maintenance_note`, `occupancy_status` (`available\|occupied\|reserved\|maintenance\|disabled`) | `slot_code` unik dalam `parking_area_id`; jumlah slot dalam area tidak boleh melebihi `parking_areas.capacity`; satu slot maksimal 1 sesi aktif. |
| `parking_gates` | `description`, `operational_status` (`operational\|maintenance\|fault\|emergency_open\|inactive`), `connection_status` (`online\|offline\|degraded`), `associated_device_id`, `last_activity_at`, `lane_name`, `barrier_type` | `code` unik dalam `location_id`; perangkat `associated_device_id` harus milik vendor yang sama; CRUD **tidak pernah** mengeksekusi perintah fisik servo/barrier. |
| `parking_rates` | `description`, `applicable_days` (JSON), `pricing_model` (`flat\|hourly\|progressive`), `base_duration_minutes`, `base_fee`, `hourly_fee`, `daily_max_fee`, `grace_period_minutes`, `effective_from`, `effective_until` | `effective_until > effective_from`; perubahan tarif tidak pernah mengubah `parking_sessions.rate_snapshot_json`. |
| `parking_rate_histories` | `parking_rate_id`, `vendor_id`, `location_id`, `changed_by_user_id`, `action`, `snapshot_json`, `change_reason`, `created_at` | Audit snapshot immutable untuk setiap create, update, activate/deactivate, atau delete tarif. |

Katalog nilai standar didefinisikan terpusat dan dapat dikembangkan di [`config/parking.php`](file:///c:/laragon/www/parkir_web/config/parking.php).

---

## 2. Service Layer & Multi-Tenant Guards

Seluruh logika bisnis berada pada namespace `App\Services\Parking`:

- [`ParkingDomainHelper`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingDomainHelper.php): Memisahkan query scoping antara platform admin (`super_admin` atau permission `manage_all_locations` menggunakan `withoutVendorScope()`), vendor tenant (strictly scoped by `resolvedVendorId()`), dan driver (`status = 'operational'`).
- [`LocationManagementService`](file:///c:/laragon/www/parkir_web/app/Services/Parking/LocationManagementService.php): CRUD lokasi, validasi kapasitas minimum vs alokasi area, upload/replace foto valid (`jpg|jpeg|png|webp`, max 2048 KB ke disk `public`), soft delete (ditolak jika masih ada sesi parkir aktif), dan pencatatan `AuditLog`.
- [`ParkingAreaManagementService`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingAreaManagementService.php): CRUD area dengan `DB::transaction` + `lockForUpdate()` pada parent `Location` untuk menjamin batas kapasitas lokasi dan mencegah kapasitas area diturunkan di bawah jumlah slot terkelola.
- [`ParkingSlotManagementService`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingSlotManagementService.php): CRUD dan transisi status slot secara atomik menggunakan `DB::transaction` + pessimistic lock (`lockForUpdate()`).
  - Menolak transisi ke `occupied` jika slot berstatus `maintenance`, `disabled`, `is_active = false`, atau sudah `occupied` (mencegah double occupancy / race condition).
  - Menolak perubahan slot ke `available`/`maintenance`/`disabled` atau penghapusan selama terdapat `parking_sessions` berstatus `active`.
- [`ParkingGateManagementService`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingGateManagementService.php): Mengelola metadata gerbang parkir (`operational_status` terpisah dari `connection_status`) tanpa memicu aktuasi fisik palang/servo (`GateCommand`).
- [`ParkingRateManagementService`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingRateManagementService.php): CRUD tarif + perekaman otomatis ke `parking_rate_histories` dan resolver deterministik `resolveApplicableRate(Location, vehicleCategory, timestamp, areaId)` untuk modul transaksi/sesi parkir berikutnya.

---

## 3. Aturan Validitas Ketersediaan (`ParkingAvailabilityService`)

[`ParkingAvailabilityService`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingAvailabilityService.php) menghitung ketersediaan real-time dalam satu kueri agregasi SQL (`SUM(CASE ...)` tanpa N+1). Suatu slot hanya dihitung **tersedia secara valid** apabila seluruh syarat berikut terpenuhi:

1. `parking_slots.is_active = 1`
2. `parking_slots.occupancy_status = 'available'`
3. `parking_slots.deleted_at IS NULL`
4. `parking_areas.status = 'active'` dan `parking_areas.deleted_at IS NULL`
5. `locations.status = 'operational'` dan `locations.deleted_at IS NULL`
6. Tidak ada baris aktif (`NOT EXISTS`) pada `parking_sessions` dengan `parking_slot_id = ps.id` dan `status = 'active'`

---

## 4. Integrasi Web Portal & OpenStreetMap (Leaflet)

- **Vendor Portal** (`/vendor/locations`, `/vendor/parking-areas`, `/vendor/parking-slots`, `/vendor/gates`, `/vendor/parking-rates`, `/vendor/parking-map`): Seluruh halaman terhubung ke database nyata melalui `VendorController` + [`ParkingWebPresenter`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingWebPresenter.php) dengan middleware `['auth', 'role:vendor', 'tenant']`. `/vendor/parking-map` menyajikan peta interaktif OpenStreetMap (Leaflet) untuk lokasi milik vendor serta skematik bay per area.
- **Super Admin Portal** (`/admin/locations`, `/admin/map`): Menampilkan seluruh lokasi lintas vendor beserta filter operator, provinsi, status operasional, dan kategori kendaraan (`vehicle_category`) di peta OpenStreetMap Indonesia.

---

## 5. Authorization Matrix (Policies & Middleware)

| Resource | Policy | Permission Required |
|---|---|---|
| `Location` | [`LocationPolicy`](file:///c:/laragon/www/parkir_web/app/Policies/LocationPolicy.php) | Vendor: `manage_locations` / `view_vendor_dashboard`; Admin: `super_admin` atau `manage_all_locations`; Driver (read operational only): `search_locations` |
| `ParkingArea` | [`ParkingAreaPolicy`](file:///c:/laragon/www/parkir_web/app/Policies/ParkingAreaPolicy.php) | Vendor: `manage_parking_areas` / `manage_locations` / `view_vendor_dashboard`; Admin: `super_admin` atau `manage_all_locations` |
| `ParkingSlot` | [`ParkingSlotPolicy`](file:///c:/laragon/www/parkir_web/app/Policies/ParkingSlotPolicy.php) | Vendor: `manage_parking_slots` / `manage_parking_areas` / `view_vendor_dashboard`; Admin: `super_admin` atau `manage_all_locations` |
| `ParkingGate` | [`ParkingGatePolicy`](file:///c:/laragon/www/parkir_web/app/Policies/ParkingGatePolicy.php) | Vendor: `manage_gates` / `open_gate` / `view_vendor_dashboard`; Admin: `super_admin` atau `manage_platform_iot` |
| `ParkingRate` | [`ParkingRatePolicy`](file:///c:/laragon/www/parkir_web/app/Policies/ParkingRatePolicy.php) | Vendor: `manage_parking_rates` / `view_vendor_dashboard`; Admin: `super_admin` atau `manage_all_locations` |

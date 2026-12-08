# NusaPark Parking REST API V1 Reference

Semua endpoint Core Parking Management V1 berada di prefix `/api/v1` dan dilindungi oleh middleware `auth.api` (Opaque Bearer Token SHA-256), `tenant` (`ResolveTenantContext`), `permission:*`, serta Eloquent Policies.

---

## 1. Autentikasi & Format Respons Standar

**Header Wajib**:
```http
Authorization: Bearer <plain_text_token>
Accept: application/json
```

**Format Sukses**:
```json
{
  "status": "success",
  "data": {},
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 15,
    "total": 1
  }
}
```

**Format Error Validasi (`422`)**:
```json
{
  "status": "error",
  "message": "Validation failed.",
  "errors": {
    "latitude": ["The latitude field must be between -90 and 90."]
  }
}
```

Status error standar: `401 Unauthenticated`, `403 Forbidden`, `404 Not Found`, `422 Unprocessable Entity`.

---

## 2. Locations Endpoints

| Method | Endpoint | Permission | Deskripsi |
|---|---|---|---|
| `GET` | `/api/v1/locations` | `view_vendor_dashboard \| manage_locations \| manage_all_locations \| search_locations` | Daftar lokasi paginated (vendor-scoped untuk vendor, semua untuk admin, hanya `operational` untuk driver). Query: `q`, `status`, `city`, `province`, `vendor_id`, `vehicle_category`, `completeness`, `sort`, `per_page`. |
| `POST` | `/api/v1/locations` | `manage_locations \| manage_all_locations` | Buat lokasi baru (mendukung `multipart/form-data` dengan file `photo` JPG/PNG/WEBP ≤ 2 MB). `vendor_id` diabaikan bagi akun vendor (selalu diikat ke tenant terotentikasi). |
| `GET` | `/api/v1/locations/{id}` | `view_vendor_dashboard \| manage_locations \| manage_all_locations \| search_locations` | Detail lokasi beserta ringkasan `availability`. |
| `PUT/PATCH` | `/api/v1/locations/{id}` | `manage_locations \| manage_all_locations` | Update lokasi dan/atau foto (memeriksa konsistensi kapasitas terhadap alokasi area). |
| `DELETE` | `/api/v1/locations/{id}` | `manage_locations \| manage_all_locations` | Soft delete lokasi (ditolak `422` jika masih ada sesi aktif). |
| `GET` | `/api/v1/locations/{id}/areas` | `view_vendor_dashboard \| manage_locations \| manage_parking_areas \| manage_all_locations` | Daftar parking area milik lokasi tersebut. |

---

## 3. Parking Areas Endpoints

| Method | Endpoint | Permission | Deskripsi |
|---|---|---|---|
| `GET` | `/api/v1/parking-areas` | `view_vendor_dashboard \| manage_locations \| manage_parking_areas \| manage_all_locations` | Daftar area paginated. Query: `location_id`, `vehicle_category`, `type`, `floor`, `status`, `q`. |
| `POST` | `/api/v1/parking-areas` | `manage_parking_areas \| manage_locations \| manage_all_locations` | Buat area baru; memvalidasi kapasitas lokasi & kepemilikan `location_id`. |
| `GET` | `/api/v1/parking-areas/{id}` | `view_vendor_dashboard \| manage_locations \| manage_parking_areas \| manage_all_locations` | Detail area beserta ringkasan ketersediaan slot. |
| `PUT/PATCH` | `/api/v1/parking-areas/{id}` | `manage_parking_areas \| manage_locations \| manage_all_locations` | Update area; kapasitas tidak boleh lebih kecil dari jumlah slot existing atau melebihi sisa kapasitas lokasi. |
| `DELETE` | `/api/v1/parking-areas/{id}` | `manage_parking_areas \| manage_locations \| manage_all_locations` | Soft delete area (ditolak jika ada sesi aktif). |

---

## 4. Parking Slots Endpoints

| Method | Endpoint | Permission | Deskripsi |
|---|---|---|---|
| `GET` | `/api/v1/parking-slots` | `view_vendor_dashboard \| manage_parking_slots \| manage_parking_areas \| manage_all_locations` | Daftar slot paginated. Query: `location_id`, `parking_area_id`, `vehicle_category`, `slot_status`, `is_active`, `q`. |
| `POST` | `/api/v1/parking-slots` | `manage_parking_slots \| manage_parking_areas \| manage_all_locations` | Tambah slot baru secara transaksional (`lockForUpdate`); memastikan unik `slot_code` dalam area & batas kapasitas area. |
| `GET` | `/api/v1/parking-slots/{id}` | `view_vendor_dashboard \| manage_parking_slots \| manage_parking_areas \| manage_all_locations` | Detail slot dan sensor terhubung. |
| `PUT/PATCH` | `/api/v1/parking-slots/{id}` | `manage_parking_slots \| manage_parking_areas \| manage_all_locations` | Update konfigurasi atau status slot (`available\|occupied\|reserved\|maintenance\|disabled`) secara atomik dengan pengecekan sesi aktif. |
| `DELETE` | `/api/v1/parking-slots/{id}` | `manage_parking_slots \| manage_all_locations` | Soft delete slot (ditolak jika `occupied` atau terdapat sesi aktif). |

---

## 5. Parking Gates Endpoints (Configuration Only)

> **Catatan Keamanan**: Seluruh operasi CRUD Gate **tidak** mengeksekusi perintah fisik palang/servo (`GateCommand`). Aktuasi palang dilakukan secara terpisah melalui endpoint kontrol terotorisasi (`/api/v1/vendor/gates/{id}/open`).

| Method | Endpoint | Permission | Deskripsi |
|---|---|---|---|
| `GET` | `/api/v1/parking-gates` | `view_vendor_dashboard \| manage_gates \| open_gate \| manage_platform_iot \| manage_all_locations` | Daftar gate paginated dengan filter `location_id`, `gate_type`, `operational_status`, `connection_status`. |
| `POST` | `/api/v1/parking-gates` | `manage_gates \| manage_all_locations` | Daftarkan gate baru (`entry\|exit\|bidirectional`) dan tautkan opsional ke `associated_device_id` milik vendor yang sama. |
| `GET` | `/api/v1/parking-gates/{id}` | `view_vendor_dashboard \| manage_gates \| open_gate \| manage_platform_iot \| manage_all_locations` | Detail konfigurasi & status koneksi gate. |
| `PUT/PATCH` | `/api/v1/parking-gates/{id}` | `manage_gates \| manage_all_locations` | Perbarui metadata, `operational_status`, dan `connection_status`. |
| `DELETE` | `/api/v1/parking-gates/{id}` | `manage_gates \| manage_all_locations` | Soft delete gate. |

---

## 6. Parking Rates & Map Markers Endpoints

| Method | Endpoint | Permission | Deskripsi |
|---|---|---|---|
| `GET` | `/api/v1/parking-rates` | `view_vendor_dashboard \| manage_parking_rates \| manage_all_locations` | Daftar tarif parkir paginated. |
| `POST` | `/api/v1/parking-rates` | `manage_parking_rates \| manage_all_locations` | Buat tarif (`flat\|hourly\|progressive`, `daily_max_fee`, `grace_period_minutes`, `applicable_days`, `effective_from`, `effective_until`) + simpan snapshot `created` ke `parking_rate_histories`. |
| `GET` | `/api/v1/parking-rates/{id}` | `view_vendor_dashboard \| manage_parking_rates \| manage_all_locations` | Detail konfigurasi tarif. |
| `PUT/PATCH` | `/api/v1/parking-rates/{id}` | `manage_parking_rates \| manage_all_locations` | Update tarif + simpan snapshot `updated` tanpa memodifikasi sesi historis. |
| `DELETE` | `/api/v1/parking-rates/{id}` | `manage_parking_rates \| manage_all_locations` | Soft delete tarif + catat snapshot `deleted`. |
| `GET` | `/api/v1/parking-rates/{id}/histories` | `view_vendor_dashboard \| manage_parking_rates \| manage_all_locations` | Riwayat perubahan tarif immutable. |
| `GET` | `/api/v1/parking-map/markers` | `view_vendor_dashboard \| manage_locations \| manage_all_locations \| search_locations` | Marker koordinat OpenStreetMap lengkap dengan jumlah area, kapasitas, dan ketersediaan valid. |

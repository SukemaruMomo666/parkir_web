# NusaPark ANPR Manual Review & Recognition History

Dokumen ini menjelaskan proses pemeriksaan manual oleh operator serta pengendalian akses riwayat dan gambar kendaraan.

## 1. Alur Pemeriksaan Manual

Operator berizin (`manage_iot_devices`, `manage_gates`, `manage_parking_sessions`, `open_gate`, atau `manage_platform_iot` melalui `AnprRecognitionPolicy::review`) dapat memeriksa capture pada `/vendor/anpr` atau melalui API:

- **Endpoint Review**: `POST /api/v1/anpr/recognitions/{id}/review`

```json
{
  "action": "correct",
  "corrected_plate": "B 1892 KRF",
  "review_notes": "Koreksi karakter Z ke 2 dari frame kamera",
  "trigger_entry": true
}
```

- **Aksi yang Didukung**:
  - `approve`: Menyetujui bacaan yang sudah ada (`review_status = approved`, `processing_status = completed`).
  - `correct`: Memperbarui `normalized_plate`, `plate_key`, serta `GateEvent` & `ParkingSession` aktif terkait **sambil menjaga `raw_plate` tidak berubah**.
  - `reject`: Menolak pengenalan (`review_status = rejected`, `processing_status = failed`).
- Setiap review mencatat `reviewed_by_user_id`, `reviewed_at`, `review_notes`, serta entri `AuditLog` (`anpr_recognition.reviewed`) dengan `old_values` dan `new_values`.

## 2. Pembatasan Akses Riwayat & Gambar

- `GET /api/v1/anpr/recognitions`, `GET /api/v1/anpr/recognitions/{id}`, `GET /api/v1/anpr/recognitions/{id}/image`, `GET /api/v1/anpr/vehicles/{plate}`:
  - **Super Admin / `manage_platform_iot`**: Akses monitoring lintas vendor.
  - **Vendor**: Hanya pengenalan dan gambar pada lokasi milik vendor tersebut (`403` lintas vendor).
  - **Driver**: Hanya diperbolehkan melihat riwayat & gambar milik kendaraannya sendiri yang terdaftar (`403` untuk pelat atau kendaraan milik driver lain).

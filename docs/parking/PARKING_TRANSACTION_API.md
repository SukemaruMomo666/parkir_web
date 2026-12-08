# NusaPark — Parking Session & Transaction API (V1)

Seluruh endpoint API V1 di bawah `/api/v1` menggunakan autentikasi Bearer token (`auth.api`), konteks multi-tenant (`tenant`), otorisasi RBAC + Policy, serta rate limiting (`throttle:parking-api` / `throttle:payment-webhook`).

---

## 1. Parking Sessions

### `POST /api/v1/parking-sessions/entry`
Mencatat kendaraan masuk dan menerbitkan tiket parkir + snapshot tarif.
* **Permission**: `manage_parking_sessions` (Vendor / Super Admin)
* **Request Body**:
```json
{
  "location_id": 1,
  "entry_gate_id": 1,
  "parking_area_id": 1,
  "parking_slot_id": 1,
  "plate_number": "B 1234 XYZ",
  "vehicle_type": "car",
  "entry_method": "anpr",
  "anpr_confidence": 96.5,
  "entry_image_path": "anpr/entry-001.jpg",
  "allow_guest": true,
  "idempotency_key": "entry-req-001"
}
```
* **Responses**: `201 Created` (atau `200 OK` bila `idempotent_replay: true`), `409 Conflict` bila sesi aktif duplikat atau slot tidak tersedia, `422 Unprocessable Entity`.

### `GET /api/v1/parking-sessions/active`
Mengembalikan daftar sesi aktif terpaginasi sesuai cakupan aktor (Driver: sesi miliknya; Vendor: sesi tenant-nya; Super Admin: lintas vendor).
* **Permission**: `view_parking_sessions|manage_parking_sessions|view_own_sessions`
* **Query Params**: `location_id`, `plate_number`, `vendor_id` (admin), `per_page`.

### `GET /api/v1/parking-sessions/{id}`
Detail lengkap sesi, tiket, lokasi, transaksi, serta live estimate jika masih terbuka.
* **Policy**: `ParkingSessionPolicy::view` (`403` untuk lintas vendor atau driver lain).

### `GET /api/v1/parking-sessions/{id}/estimate`
Estimasi biaya parkir berjalan (`is_final: false`) tanpa memodifikasi database.

### `POST /api/v1/parking-sessions/{id}/calculate`
Menghitung ulang dan menyimpan biaya resmi (`calculated_fee`, `total_fee`, `duration_minutes`) berdasarkan `rate_snapshot_json`.
* **Permission**: `manage_parking_sessions|view_own_sessions`

### `PATCH /api/v1/parking-sessions/{id}/plate`
Koreksi manual plat nomor (misal hasil ANPR berkeyakinan rendah) dengan pencatatan audit log.
* **Permission**: `manage_parking_sessions`
* **Body**: `{"plate_number": "B 1234 XYZ", "reason": "OCR character review"}`

### `POST /api/v1/parking-sessions/{id}/exit`
Memproses validasi dan otorisasi keluar kendaraan (backend only, tanpa aktuasi servo fisik).
* **Body**: `{"ticket_token": "...", "exit_gate_id": 2, "confirm_exit": true, "exit_idempotency_key": "exit-001"}`
* **Responses**:
  * `200 OK`: keluar diotorisasi (`exit_authorized: true`, slot dilepas ke `available`, tiket menjadi `used`).
  * `402 Payment Required`: biaya > 0 dan belum lunas (`status` berubah ke `payment_pending`).
  * `409 Conflict`: sesi sudah `completed` atau `cancelled`.

---

## 2. Parking Tickets

### `GET /api/v1/tickets/{token}/validate`
Memvalidasi token QR tiket terhadap integritas HMAC, database, siklus tiket, dan otorisasi pengguna.
* **Permission**: `view_parking_sessions|manage_parking_sessions|view_own_sessions|open_gate`
* **Responses**: `200 OK` (`valid: true`), `422 Unprocessable Entity` (`INVALID_TOKEN_SIGNATURE`, `TICKET_ALREADY_USED`, `TICKET_CANCELLED`, `TICKET_EXPIRED`, `SESSION_CLOSED`), `403 Forbidden`.

---

## 3. Payments & Webhooks

### `POST /api/v1/payments`
Membuat percobaan pembayaran baru (tanpa menandai lunas langsung).
* **Permission**: `make_payments|manage_transactions|manage_parking_sessions`
* **Body**: `{"parking_session_id": 10, "payment_method_code": "qris", "gateway_provider": "sandbox", "idempotency_key": "pay-001"}`
* **Responses**: `201 Created` (`200 OK` jika replay), `409 Conflict` jika sudah dibayar (mencegah double payment).

### `GET /api/v1/payments/{id}`
Mengambil detail percobaan pembayaran berdasarkan ID (`PaymentPolicy::view`).

### `POST /api/v1/webhooks/payments/{provider}`
Endpoint webhook gateway publik dengan proteksi HMAC-SHA256 (`X-NusaPark-Signature`) dan `throttle:payment-webhook`.
* **Header**: `X-NusaPark-Signature: <hmac_sha256(raw_body, webhook_secret)>`
* **Body**:
```json
{
  "event_id": "evt-001",
  "payment_reference": "PAY-20261208-XXXXXX",
  "vendor_id": 1,
  "amount": 9000,
  "status": "paid"
}
```
* **Responses**: `200 OK` (`duplicate: true` saat replay), `401 Unauthorized` (signature tidak valid), `403 Forbidden` (ketidakcocokan tenant), `422 Unprocessable Entity` (nominal tidak cocok).

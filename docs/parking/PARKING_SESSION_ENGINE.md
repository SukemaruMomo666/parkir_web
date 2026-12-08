# NusaPark — Parking Session Engine

Dokumen ini menjelaskan arsitektur manajemen sesi parkir (`parking_sessions`) dan tiket digital (`parking_tickets`) pada fase 5 NusaPark (`c:\laragon\www\parkir_web`).

## 1. Pemisahan Status Operasional vs Status Pembayaran

`parking_sessions` memisahkan siklus operasional kendaraan dan status finansial agar kedua proses tidak saling menimpa:

| Kolom | Tujuan | Nilai Valid |
|---|---|---|
| `status` | Siklus hidup kendaraan di area parkir | `pending_entry`, `active`, `payment_pending`, `exit_authorized`, `completed`, `cancelled`, `exception` *(plus alias lama: `awaiting_payment`, `paid_ready_exit`, `flagged`)* |
| `payment_status` | Status penyelesaian biaya | `unpaid`, `pending`, `paid`, `waived`, `failed`, `expired`, `refunded`, `partially_refunded` |

## 2. Alur Kendaraan Masuk (Vehicle Entry)

Ditangani oleh [`ParkingSessionService::recordEntry()`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingSessionService.php):

1. **Idempotency Guard**: Jika `idempotency_key` sudah pernah diproses, mengembalikan sesi & tiket yang sama secara idempoten (`200 OK`, `idempotent_replay: true`) setelah memverifikasi hak akses `ParkingSessionPolicy::view`.
2. **Validasi Infrastruktur**: Memeriksa status `Location` (`operational`/`active`), kepemilikan & arah `ParkingGate` (`entry`/`bidirectional`), kesesuaian `ParkingArea`, serta mengunci `ParkingSlot` opsional menggunakan `lockForUpdate()` agar status `available` tidak mengalami race condition.
3. **Resolusi Kendaraan & Tamu**: Mencari `Vehicle` berdasarkan `vehicle_id` atau normalisasi nomor polisi. Jika tidak ditemukan, sistem mengizinkan kendaraan tamu (`user_id = null`, `vehicle_id = null`) apabila kebijakan tamu aktif (`allow_guest`).
4. **Pencegahan Sesi Aktif Ganda**: Mengunci sesi terbuka di lokasi tersebut dan menolak (`409 Conflict`, `DUPLICATE_ACTIVE_SESSION`) jika plat nomor yang sama masih memiliki sesi terbuka di lokasi yang sama (`allow_duplicate_active_sessions = false`).
5. **Immutable Tariff Snapshot**: Memilih `ParkingRate` aktif paling spesifik (area > lokasi) saat masuk dan menyimpan snapshot lengkap ke `rate_snapshot_json` termasuk `timezone` lokasi.
6. **Penerbitan Tiket & Aktivasi**: Membuat `parking_sessions` (`pending_entry` → `active`), mengubah slot ke `occupied`, menerbitkan 1 `parking_tickets` aktif via `ParkingTicketService::issueForSession()`, dan mencatat ke `audit_logs`.

## 3. Dukungan ANPR & Koreksi Plat Manual

* Entri dengan `entry_method = anpr` menyimpan `anpr_raw_plate`, `anpr_confidence`, dan `entry_image_path`.
* Sistem tidak mengasumsikan OCR ANPR selalu akurat 100%. Operator terotorisasi dapat mengoreksi plat nomor via `PATCH /api/v1/parking-sessions/{id}/plate` ([`ParkingSessionService::correctPlate()`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingSessionService.php)).
* Koreksi menyimpan `plate_corrected_at`, `plate_corrected_by`, mempertahankan `anpr_raw_plate`, menautkan kembali `vehicle_id` bila plat cocok dengan kendaraan terdaftar, serta mencatat `old_values` dan `new_values` di `audit_logs`.

## 4. Tiket Parkir & Validasi QR Token

Ditangani oleh [`ParkingTicketService`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingTicketService.php):

* Format `qr_token`: `<nonce_hex>.<hmac_sha256_24>` dan `qr_payload`: `nusapark://ticket/{qr_token}`. **Tidak menyimpan data pribadi (nama, email, HP, plat) di dalam payload QR.**
* Validasi (`GET /api/v1/tickets/{token}/validate`):
  1. Verifikasi integritas HMAC token sebelum query DB (`INVALID_TOKEN_SIGNATURE`).
  2. Cek `ParkingTicket` di DB (`TICKET_NOT_FOUND`), lalu verifikasi otorisasi pemilik/tenant melalui `ParkingSessionPolicy::view` (`403 Forbidden` jika bukan pemilik/vendor terkait).
  3. Tolak tiket berstatus `used`/`completed` (`TICKET_ALREADY_USED`), `cancelled` (`TICKET_CANCELLED`), `expired` (`TICKET_EXPIRED`), atau sesi yang sudah ditutup (`SESSION_CLOSED`).

## 5. Alur Kendaraan Keluar (Vehicle Exit)

Ditangani oleh [`ParkingSessionService::processExit()`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingSessionService.php):

* **Tahap ini hanya memproses otorisasi backend (tidak mengontrol aktuasi servo/palang fisik).**
* Dapat dipicu dengan `session_id`, `ticket_token`, atau `plate_number + location_id`, dengan dukungan `exit_idempotency_key`.
* Menghitung biaya final berdasarkan `rate_snapshot_json` sampai waktu keluar:
  * **Jika `total_fee > 0` dan belum lunas**: mengembalikan `402 Payment Required` (`payment_required: true`, `exit_authorized: false`), mengubah status sesi ke `payment_pending`, dan tetap menjaga slot berstatus `occupied`.
  * **Jika lunas (`paid`/`settled`) atau `total_fee == 0` (masa tenggang / grace period)**: mengatur `exit_authorized_at`, menandai sesi `completed` (jika `confirm_exit = true`), menandai tiket `used`, membebaskan `parking_slot` kembali ke `available`, dan mencatat ke `audit_logs`.

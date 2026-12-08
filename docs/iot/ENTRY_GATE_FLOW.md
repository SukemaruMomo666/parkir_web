# NusaPark Entry Gate Flow (Tahap A–E)

Dokumen ini menjelaskan alur masuk kendaraan otomatis antara ESP32 dan backend NusaPark.

## Tahap A — Deteksi Kendaraan (`POST /api/v1/iot/gates/vehicle-detected`)
1. Sensor lintasan / magnetik mendeteksi kedatangan kendaraan dan kamera mengambil gambar.
2. ESP32 mengirim event ke backend. Server memvalidasi kepemilikan perangkat & gerbang, menandai `parking_gates.vehicle_present = true`, mencatat `gate_events` (`vehicle_detected`), serta mengirim `DISPLAY_MESSAGE` ke LCD (`KENDARAAN TERDETEKSI`).

```json
{
  "gate_id": 1,
  "sensor_type": "magnetic_sensor",
  "capture_status": "captured",
  "image_path": "/captures/entry-gate1-001.jpg",
  "simulated": true
}
```

## Tahap B — Evaluasi ANPR (`POST /api/v1/iot/gates/anpr-result`)
Backend memproses capture melalui `AnprProviderInterface` (saat ini terikat `SimulatedAnprProvider` yang bertanda `simulated: true`).
- Jika pelat kosong atau `confidence_score < config('iot.gate_control.anpr_min_confidence')` (default `85.0%`):
  - Backend mengembalikan HTTP `202` (`decision: manual_review_required`, `gate_opened: false`).
  - Tidak membuat sesi parkir maupun perintah `OPEN_GATE`.
  - Event ditandai `Pending Review` pada dashboard `/vendor/anpr` + LCD menampilkan `BUTUH VERIFIKASI`.

## Tahap C — Sesi Parkir, Tiket Unik, & `OPEN_GATE`
Jika ANPR memenuhi syarat (HTTP `201`, atau `200` idempoten saat retry):
1. `ParkingSessionService::recordEntryForDevice()` membuat `ParkingSession` (`Active`), `ParkingTicket` unik, alokasi slot (bila dipilih), dan snapshot tarif permanen.
2. `idempotency_key` memastikan pengiriman ulang tidak menggandakan sesi maupun perintah `OPEN_GATE`.
3. Backend mengantrekan perintah `OPEN_GATE` dan `DISPLAY_MESSAGE` (`AKSES DITERIMA`) tanpa menyertakan PII pengguna.

```json
{
  "idempotency_key": "entry-anpr-evt-100",
  "plate_number": "B 7123 NP",
  "confidence_score": 94.5,
  "vehicle_type": "car",
  "image_path": "/captures/b7123np.jpg"
}
```

## Tahap D & E — Buka Palang & Konfirmasi Kendaraan Lewat
1. ESP32 mem-polling `/commands`, memverifikasi `gate_id`, `command_uuid`, dan TTL, menggerakkan servo SG90, mengirim `/acknowledge` dan `/result` (`executed`).
2. Saat sensor magnetik mendeteksi kendaraan selesai melintas (`vehicle_passed`, `vehicle_present: false`) via `POST /api/v1/iot/gates/sensor-events`, backend mencatat event dan menerbitkan `CLOSE_GATE` + reset LCD idle.
3. Bila timeout sensor habis tanpa konfirmasi, ESP32 mengirim `sensor_timeout_recovery` dan server mencatat log peringatan tanpa menutup paksa ketika kendaraan masih terdeteksi.

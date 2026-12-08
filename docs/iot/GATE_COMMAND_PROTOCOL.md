# NusaPark Gate Command Protocol Specification

Dokumen ini mendefinisikan struktur perintah gerbang (`gate_commands`), transisi status, pencegahan duplikasi, kedaluwarsa, serta contoh payload JSON.

## 1. Jenis Perintah (`App\Enums\GateCommandType`)

- `OPEN_GATE` — Buka palang SG90 pada gerbang tujuan.
- `CLOSE_GATE` — Tutup palang SG90 (diblokir server & firmware bila `vehicle_present == true`).
- `DISPLAY_MESSAGE` — Tampilkan pesan status pada LCD ST7789 (tanpa PII pengemudi).
- `DISPLAY_PAYMENT_QR` — Tampilkan nominal tagihan & QR pembayaran resmi dari payment gateway.
- `RESET_DEVICE` — Reset software perangkat.
- `GET_DEVICE_STATUS` — Meminta sinkronisasi status perangkat.

## 2. Siklus Hidup Status (`App\Enums\GateCommandStatus`)

`pending` → `delivered` (saat polling `GET /commands`) → `acknowledged` / `executing` → `executed` atau `failed`

Status terminal lain: `expired`, `cancelled`. (Alias `queued` / `sent` tetap dipertahankan untuk kompatibilitas Phase 6.)

## 3. Contoh Payload JSON

### Polling Perintah oleh ESP32 (`GET /api/v1/iot/devices/commands`)

```json
{
  "status": "success",
  "data": [
    {
      "id": 14,
      "command_uuid": "c48b9c21-51a4-4f2d-9f4c-0d1c8819e001",
      "gate_id": 1,
      "iot_device_id": 2,
      "parking_session_id": 45,
      "command_type": "OPEN_GATE",
      "source": "entry_anpr_verified",
      "payload": {
        "action": "open",
        "direction": "entry",
        "session_code": "SES-20261208-AB12CD",
        "ticket_number": "TCK-20261208-XYZ",
        "plate_number": "B 7123 NP",
        "auto_close_delay_seconds": 5,
        "gate_code": "ENT-A1",
        "gate_id": 1
      },
      "status": "delivered",
      "issued_at": "2026-12-08T04:30:00+00:00",
      "delivered_at": "2026-12-08T04:30:01+00:00",
      "expires_at": "2026-12-08T04:30:30+00:00"
    }
  ]
}
```

### Acknowledgment (`POST /api/v1/iot/devices/commands/{id}/acknowledge`)

```json
{
  "status": "acknowledged",
  "message": "Servo moving to open angle",
  "ack_payload": {
    "gate_id": 1
  }
}
```

### Laporan Hasil Eksekusi (`POST /api/v1/iot/devices/commands/{id}/result`)

```json
{
  "status": "executed",
  "result_payload": {
    "servo_angle": 90,
    "servo_status": "open"
  }
}
```

Jika perintah sudah berstatus `executed`, pengiriman ulang `/result` ditolak `409 COMMAND_ALREADY_EXECUTED`. Jika melewati `expires_at`, ditolak `409 COMMAND_EXPIRED`. Perangkat lain selain pemilik `iot_device_id` / `gate_id` ditolak `403 Forbidden`.

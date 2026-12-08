# NusaPark IoT Telemetry & Sensor Payload Structure

Dokumen ini mendefinisikan struktur telemetry dan sensor pada tabel `device_telemetry` (`App\Models\DeviceTelemetry`) dan endpoint `POST /api/v1/iot/devices/telemetry`.

## 1. Kolom & Relasi `device_telemetry`

Setiap record telemetry bersifat append-only (`UPDATED_AT = null`) dan terhubung langsung ke:
- `vendor_id` (wajib milik perangkat terautentikasi)
- `location_id` (wajib milik perangkat terautentikasi)
- `iot_device_id` (wajib ID perangkat terautentikasi)
- `gate_id` (diambil dari perangkat atau divalidasi harus berada pada `vendor_id` & `location_id` yang sama)
- `idempotency_key` (unik opsional untuk mencegah duplikasi retry jaringan ESP32)
- Metrik terstruktur: `metric_type`, `metric_value`, `cpu_temp`, `free_heap`, `rssi`, `voltage`, `sensor_state`, `servo_angle`
- Payload fleksibel JSON: `payload_json`
- Timestamp: `recorded_at` (waktu server), `device_measured_at` (waktu pengukuran opsional perangkat)

## 2. Jenis Telemetry yang Didukung

Didefinisikan pada `config/iot.php` (`telemetry_types`):
- `magnetic_sensor` — Status deteksi kendaraan (`vehicle_detected`, `clear`, dll.)
- `servo_status` — Status/sudut posisi aktuator servo (`servo_angle`, `open`/`closed`)
- `camera_status` — Kesehatan kamera ESP32-S3 OV5640 / ANPR
- `qr_scanner_status` — Status kesiapan pemindai QR
- `lcd_status` — Status tampilan LCD gerbang
- `device_temperature` / `cpu_temp` — Suhu mikrokontroler (°C)
- `voltage` — Tegangan suplai (V)
- `network_signal` / `rssi` — Kekuatan sinyal WiFi/jaringan (dBm)

## 3. Contoh Payload & Idempotency

```json
{
  "idempotency_key": "tel-mag-20261208-001",
  "metric_type": "magnetic_sensor",
  "metric_value": "vehicle_detected",
  "sensor_state": "triggered",
  "cpu_temp": 42.1,
  "voltage": 4.98,
  "rssi": -61,
  "payload": {
    "coil_mv": 312,
    "qr_scanner_status": "ready"
  }
}
```

- Pengiriman ulang `idempotency_key` yang sama oleh perangkat yang sama mengembalikan record sebelumnya (`200 OK`, `idempotent_replay: true`).
- Penggunaan `idempotency_key` milik perangkat lain mengembalikan `409 Conflict` (`IDEMPOTENCY_KEY_CONFLICT`).
- Upaya mengirim telemetry dengan `gate_id` milik vendor/lokasi lain ditolak dengan `403 Forbidden`.
- Field sensitif dalam payload otomatis disanitasi menjadi `[REDACTED]`.

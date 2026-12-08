# NusaPark Gate Control & ESP32 Communication Architecture

Dokumen ini menjelaskan arsitektur kendali gerbang otomatis NusaPark pada Phase 7, di mana **Laravel backend menjadi satu-satunya pusat pengambilan keputusan bisnis** dan perangkat ESP32 bertindak sebagai terminal eksekusi sensor, kamera, LCD, serta palang SG90 yang terautentikasi.

## 1. Prinsip Arsitektur

```
ESP32 Controller ──(HTTPS + X-Device-Id / X-Device-Secret)──▶ Laravel API v1
       ▲                                                            │
       │                                          Validasi Bisnis (Gate / Sesi / Bayar)
       │                                                            │
       └────── Polling Perintah / Gate Command Engine ◀─────────────┘
               (OPEN_GATE, CLOSE_GATE, DISPLAY_MESSAGE, DISPLAY_PAYMENT_QR)
```

1. **Zero Autonomous Gate Decision di ESP32**: ESP32 tidak pernah mengizinkan kendaraan masuk/keluar sendiri tanpa perintah dari backend.
2. **Mekanisme Komunikasi**: Polling HTTP terjadwal (`GET /api/v1/iot/devices/commands`) dipadukan endpoint event/status terautentikasi di `routes/api.php` (`throttle:iot-device`, `auth.device`). Belum memerlukan broker MQTT tambahan agar kompleksitas operasional tetap minimal.
3. **Otorisasi Berlapis**:
   - Endpoint perangkat menggunakan `AuthenticateIoTDevice` (`X-Device-Id` + `X-Device-Secret` ter-hash SHA-256).
   - Endpoint kontrol manual operator (`POST /api/v1/gates/{id}/commands` dan `POST /vendor/gates/{id}/command`) wajib menggunakan permission `open_gate` (`ParkingGatePolicy::control`), alasan tertulis, konfirmasi keselamatan, dan audit log.

## 2. Komponen Backend Utama Phase 7

- `App\Services\IoT\GateCommandService`: Penerbitan perintah unik (`command_uuid`), TTL (`expires_at`), polling, acknowledgement, laporan hasil eksekusi (`executed`/`failed`), proteksi duplikasi `OPEN_GATE`, serta safety interlock `vehicle_present`.
- `App\Services\IoT\GateControlService`: Orkestrasi deteksi kendaraan masuk (`handleVehicleDetected`), analisis ANPR (`handleAnprResult`), validasi tiket keluar & tagihan (`handleExitTicketScan`), otorisasi keluar pasca webhook pembayaran (`onPaymentSettledForSession`), serta konfirmasi sensor lewat (`handleSensorEvent`).
- `App\Services\IoT\Anpr\Contracts\AnprProviderInterface` & `SimulatedAnprProvider`: Adapter ANPR modular (eksplisit bertanda `simulated: true` sampai engine OCR produksi terpasang).
- `App\Services\Parking\ParkingSessionService` & `App\Services\Payment\ParkingPaymentService`: Hook transaksi perangkat (`recordEntryForDevice`, `authorizeExitForDevice`, `completeAuthorizedExitBySensor`, `initiatePaymentForDevice`).

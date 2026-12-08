# NusaPark Exit Gate Flow (QR Scan, Payment & Exit Completion)

Dokumen ini menjelaskan alur kendaraan keluar berbasis validasi QR tiket, settlement webhook payment gateway, dan konfirmasi sensor lintasan.

## Tahap A — Pemindaian QR Tiket (`POST /api/v1/iot/gates/scan-ticket`)

QR hanya berisi token referensi aman (`qr_token` / URI `nusapark://ticket/...`) tanpa data pribadi pengemudi.

```json
{
  "gate_id": 2,
  "qr_token": "NP-TCK-SIGNED-TOKEN",
  "payment_method_code": "qris"
}
```

Backend memvalidasi:
- Keabsahan signature token QR (`ParkingTicketService::validateToken`).
- Kepemilikan `vendor_id` & `location_id` yang cocok dengan perangkat (`403` bila lintas vendor/lokasi, `422` bila token tidak valid/sudah dipakai).
- Status sesi masih aktif & perhitungan tarif final aktual.

## Tahap B — Pembayaran Belum Selesai (`402 Payment Required`)
Jika tagihan > 0 dan belum lunas:
1. `ParkingPaymentService::initiatePaymentForDevice()` membuat atau memakai ulang `Payment` aktif dari `PaymentGatewayManager` (`SandboxPaymentGatewayAdapter` atau gateway produksi). **Tidak pernah menerbitkan QR pembayaran palsu.**
2. Sesi berpindah ke `payment_pending` dan terhubung ke `exit_gate_id`.
3. Backend mengantrekan perintah `DISPLAY_PAYMENT_QR` berisi nominal IDR, `payment_reference`, dan `qr_payload` untuk ditampilkan di LCD ST7789. Perintah `OPEN_GATE` **tidak** dibuat.

## Tahap C — Konfirmasi Pembayaran via Webhook
1. Gateway mengirim webhook terenkripsi HMAC (`POST /api/v1/webhooks/payments/{provider}`).
2. `ParkingPaymentService::handleWebhook()` memverifikasi signature dan jumlah bayar, mengubah status ke `Paid`, memindahkan sesi ke `exit_authorized` (**belum** `completed`), serta memanggil `GateControlService::onPaymentSettledForSession()` untuk mengantrekan `OPEN_GATE` dan `DISPLAY_MESSAGE` (`LUNAS - TERIMA KASIH`) ke gerbang keluar.
3. Jika sesi masih dalam masa tenggang (*grace period*, tarif 0), `/scan-ticket` langsung mengotorisasi keluar (`200`) dengan status `exit_authorized` dan menerbitkan `OPEN_GATE`.

## Tahap D — Kendaraan Keluar via Sensor (`POST /api/v1/iot/gates/sensor-events`)
Setelah palang terbuka dan kendaraan melewati sensor (`event_type: vehicle_passed`, `vehicle_present: false`):
1. `ParkingSessionService::completeAuthorizedExitBySensor()` menandai sesi `completed` (`exited_at`), mengubah `ParkingTicket` ke `used`, dan membebaskan `ParkingSlot` kembali ke `available`.
2. Backend menerbitkan perintah aman `CLOSE_GATE` dan mereset LCD ke tampilan idle.

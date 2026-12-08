# NusaPark — Payment Architecture & Webhook Security

Dokumen ini menjelaskan arsitektur transaksi (`transactions`), percobaan pembayaran (`payments`), gateway adapter, dan verifikasi webhook pada NusaPark.

## 1. Pemisahan `transactions` dan `payments`

| Tabel | Peran | Manfaat Arsitektural |
|---|---|---|
| `transactions` | Ledger tagihan induk per sesi parkir / reservasi | Menjaga referensi tagihan tunggal (`TRX-...`), audit rekonsiliasi, jumlah bruto & bersih vendor |
| `payments` | Catatan setiap **percobaan pembayaran** (`PAY-...`) | Jika upaya pertama gagal (`failed`) atau kadaluarsa (`expired`), driver dapat mencoba lagi dan riwayat kegagalan sebelumnya tetap tersimpan permanen |
| `payment_webhook_logs` | Log imutabel seluruh callback webhook gateway | Audit forensik, penolakan signature tidak valid, dan pencegahan replay via kunci unik `(provider, event_id)` |

## 2. Gateway Adapter Pattern (Sandbox Mock Adapter)

Seluruh komunikasi payment gateway menggunakan kontrak [`PaymentGatewayInterface`](file:///c:/laragon/www/parkir_web/app/Services/Payment/Contracts/PaymentGatewayInterface.php) yang dikelola oleh [`PaymentGatewayManager`](file:///c:/laragon/www/parkir_web/app/Services/Payment/PaymentGatewayManager.php).

* **Adapter saat ini**: [`SandboxPaymentGatewayAdapter`](file:///c:/laragon/www/parkir_web/app/Services/Payment/Adapters/SandboxPaymentGatewayAdapter.php) (diberi label jelas sebagai **Sandbox / Mock Mode** pada konfigurasi [`config/payments.php`](file:///c:/laragon/www/parkir_web/config/payments.php) dan UI).
* Metode `createCharge()` menghasilkan `external_payment_id` (`SBX-...`), `qr_payload`, `checkout_url`, dan `expires_at` **tanpa menandai pembayaran lunas**.

## 3. Aturan Keamanan Pembayaran

1. **Anti Client-Side Settlement**:
   * Frontend maupun endpoint `POST /api/v1/payments` tidak pernah menerima nominal dari client dan tidak pernah langsung menandai `paid`. Nominal dihitung ulang oleh backend melalui [`ParkingPricingEngine`](file:///c:/laragon/www/parkir_web/app/Services/Parking/ParkingPricingEngine.php).
   * Model [`Payment::rejectUntrustedClientSettlement()`](file:///c:/laragon/www/parkir_web/app/Models/Payment.php) memblokir upaya penyelesaian tidak terverifikasi.
2. **Verifikasi Signature HMAC Webhook**:
   * `POST /api/v1/webhooks/payments/{provider}` memverifikasi header `X-NusaPark-Signature` dengan HMAC-SHA256 atas raw request body menggunakan `hash_equals()`.
   * Signature salah/kosong ditolak dengan `401 Unauthorized` dan dicatat ke `payment_webhook_logs` (`signature_valid = false, processing_status = rejected`).
3. **Perlindungan Replay & Duplikasi**:
   * Setiap event wajib membawa `event_id`. Jika pasangan `(provider, event_id)` sudah pernah diproses, sistem mengembalikan `200 OK` (`duplicate: true`) secara idempoten tanpa memutasi saldo/status.
   * Pembayaran ganda pada sesi/transaksi yang sudah lunas ditolak di `POST /api/v1/payments` dengan `409 Conflict`.
4. **Isolasi Tenant & Lock Konkurensi**:
   * Jika payload webhook menyertakan `vendor_id` yang tidak cocok dengan `payment.vendor_id`, sistem menolak dengan `403 Forbidden` (`Vendor boundary mismatch`).
   * Seluruh perubahan status dijalankan di dalam `DB::transaction()` dengan `lockForUpdate()` pada baris `Payment`, `Transaction`, dan `ParkingSession`.
   * Untuk status `paid`, nominal pada webhook diverifikasi persis sama dengan `payment.amount`.

# NusaPark Security & Safety Testing Report (Phase 13)

## 1. Ringkasan Pengujian Keamanan

| Aspek Keamanan | Mekanisme Implementasi | Bukti Pengujian | Status |
|---|---|---|---|
| **Broken Access Control / RBAC** | `RoleMiddleware`, `RequirePermission`, Laravel Policies (`Gate::forUser`), Guard UI di Desktop & Mobile | `Phase3SecurityAndRbacTest`, `Phase13EcosystemIntegrationTest::test_01/02`, `Phase13SystemIntegrationAndE2ETest::test_01` | **PASS** |
| **Multi-Tenant Vendor Isolation** | `ResolveTenantContext`, `VendorScope` (`BelongsToVendor`), `TenantGuardService`, validasi scoped query pada semua controller API & portal web | `MultiTenantIsolationTest`, `Phase13EcosystemIntegrationTest::test_02` (termasuk fix **BUG-01**) | **PASS** |
| **IDOR (Cross-User & Cross-Vendor)** | Scope eksplisit `ownedByDriver`, `$user->vehicles()->find($id)`, `Gate::authorize('view', ...)` di Reservations, Sessions, Payments, Notifications, Devices | `ApiVehicleCrudTest`, `Phase13SystemIntegrationAndE2ETest::test_06`, `Phase13EcosystemIntegrationTest::test_02` | **PASS** |
| **SQL Injection** | Eloquent Query Builder & parameterized bindings di seluruh pencarian (`?q=`, `plate_number`) | `Phase13SystemIntegrationAndE2ETest::test_06` | **PASS** |
| **XSS Prevention** | Blade auto-escaping `{{ }}`, React/Flutter text rendering, API JSON responses (`application/json`) | `Phase13EcosystemIntegrationTest::test_06` (JSON persistence verified) | **PASS** |
| **CSRF (Web Session Auth)** | Laravel default `VerifyCsrfToken` pada web routes (`routes/web.php`); API stateless menggunakan Bearer token (bukan cookie session) | Konfigurasi middleware Laravel | **PASS** |
| **Token Leakage & Credential Query Blocking** | Token tidak disimpan di `localStorage` Desktop atau plaintext `SharedPreferences` Mobile; kredensial query string ditolak `400`; redaksi kunci sensitif (`secret`, `token`, `password`, `qr_token`) di `EventCenterService` & `IoTCommunicationService` | `AuthController::login`, `AuthenticateIoTDevice`, `controlCenter.test.tsx #01`, `nusapark_mobile_test.dart`, `Phase13SystemIntegrationAndE2ETest::test_06` | **PASS** |
| **Account Deactivation & Revocation** | Pengecekan `$user->isInactive()` pada `AuthenticateApiToken`, `ResolveTenantContext`, dan `RoleMiddleware` | `Phase13EcosystemIntegrationTest::test_01` (`403` API & redirect `/login` Web) | **PASS** |
| **Rate Limiting** | Login & forgot-password (`5/min`), `parking-api`, `iot-api`, `iot-device`, `payment-webhook` | `Phase13EcosystemIntegrationTest::test_01` (`429` pada attempt ke-6) | **PASS** |
| **Webhook Forgery & Amount Tampering** | Verifikasi cryptographic HMAC signature (`PaymentWebhookApiController` + `SandboxPaymentGatewayAdapter` / provider adapters), pengecekan nominal & `vendor_id` | `Phase5SessionAndTransactionTest`, `Phase13SystemIntegrationAndE2ETest::test_06`, `Phase13EcosystemIntegrationTest::test_05` | **PASS** |
| **Command Replay & Expired Command** | Server-side status lifecycle + `expires_at` filtering & validation (`COMMAND_ALREADY_EXECUTED`, `COMMAND_TERMINAL_STATE`, `COMMAND_EXPIRED`), plus firmware `CommandGuard` + `expires_at_epoch` / `server_epoch` (**BUG-03** fixed) | `Phase7GateControlAndEsp32Test`, `Phase13EcosystemIntegrationTest::test_04` | **PASS (Backend)** / **NOT TESTED (C++ Binary)** |

---

## 2. Keamanan Mekanis Palang Gerbang (Gate Safety Analysis)

1. **Software Interlock (Tersedia & Teruji)**:
   - `GateCommandService::issueCommand()` menolak penerbitan `CLOSE_GATE` dengan `409 VEHICLE_PRESENT_SAFETY_INTERLOCK` bila `parking_gates.vehicle_present == true` (kecuali explicit override).
   - Firmware `ServoController::closeBarrier(bool vehiclePresent)` dan `CommandGuard::validateExecution()` menolak menutup palang jika sensor melaporkan kendaraan masih berada di jalur.
   - Manual gate command pada API, Desktop, dan Mobile mewajibkan alasan minimum 4 karakter (`reason`) dan konfirmasi `safety_acknowledged: true` yang dicatat ke `AuditLog`.
2. **Batasan Hardware Sensor Magnetik Tunggal (Penting untuk Produksi)**:
   - Sensor magnetik tunggal **tidak cukup** secara fisik untuk menjamin keselamatan kendaraan maupun pejalan kaki/sepeda motor berukuran kecil ketika palang bergerak turun (blind spot saat kendaraan berhenti sebagian atau objek non-ferromagnetik).
   - **Rekomendasi Wajib Sebelum Operasional Lapangan**: Pasang sensor sekunder independen secara fisik (seperti **infrared photo-beam safety sensor** dan/atau **inductive loop detector** + limit switch/current-sense overload pada motor barrier) serta uji interlock langsung di perangkat keras sebelum menghubungkan aktuator berdaya penuh.

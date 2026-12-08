# NusaPark Integration Status Matrix (Phase 13)

Tanggal Audit & Pengujian: **2026-12-08**

## 1. Ringkasan Status Ekosistem

| Komponen | Status | Keterangan Bukti Nyata |
|---|---|---|
| **Website NusaPark (Laravel 13, Blade, Tailwind)** | **PASS** | Route web portal driver/vendor/admin, Blade views, auth session, CSRF, dan multi-tenant access terverifikasi dalam suite Laravel PHPUnit (`194 tests, 1556 assertions`), tanpa database terpisah. |
| **Desktop Application (Tauri 2, React, TS, Vite)** | **PASS** *(UI/Service)* / **NOT TESTED** *(Tauri Binary)* | Seluruh 10 test Vitest & build produksi `tsc -b && vite build` lulus (`GateService` telah diselaraskan ke kontrak flat `GateCommandResource`). Packaging binary Rust/Tauri native belum dijalankan. |
| **Mobile Application (Flutter, Dart, Material 3)** | **PARTIAL** | `flutter analyze` (`No issues found!`) & `flutter test` (`7/7 passed`) lulus, `gate_service.dart` selaras. Build Android APK gagal di lingkungan offline (`dl.google.com` tidak terjangkau), pengujian perangkat/emulator live belum dijalankan, FCM & Google Mobile OAuth belum terkonfigurasi. |
| **Backend REST API Laravel (`/api/v1`)** | **PASS** | Seluruh modul API V1 terpusat, kontrak konsisten, rate-limited, teraudit, dan teruji oleh 194 test PHPUnit. |
| **Database Utama** | **PASS** *(Migrasi & Relasi)* | Skema, foreign keys, rollback/remigrate, `VendorScope`, dan `rate_snapshot_json` lulus di SQLite in-memory testing. Pengujian beban di MySQL production server belum dijalankan. |
| **Komunikasi ESP32 (`firmware/esp32`)** | **PARTIAL** | Backend IoT endpoints + perbaikan sinkronisasi epoch (`expires_at_epoch` & `server_epoch`) + telemetri key selaras lulus via API test. Kompilasi firmware C++ & koneksi hardware fisik belum diuji (`g++`/`pio` tidak tersedia). |
| **Kamera OV5640 & ANPR** | **PARTIAL** | Pipeline upload, provider adapter, confidence review, dan koreksi plat operator lulus di backend (mock/simulated adapter) serta Desktop/Mobile UI. Kamera fisik OV5640 & provider OCR produksi pihak ketiga belum diuji live. |
| **Servo SG90, LCD ST7789 & Sensor Magnetik** | **PARTIAL** | Logika safety interlock & sequence sensor di backend dan firmware C++ telah diperiksa & diuji di sisi API backend; aktuator & sensor fisik belum diuji lapangan. |
| **Payment Gateway** | **PASS** *(Sandbox & Webhook)* / **NOT TESTED** *(Live Production)* | Charge initiation, idempotency, HMAC signature verification, anti-tamper nominal, failed/expired handling, dan duplicate replay protection lulus menggunakan `SandboxPaymentGatewayAdapter`. Kredensial live gateway eksternal belum diaktifkan. |
| **External Integrations (OSM / Legacy Adapters / FCM)** | **PARTIAL** | OpenStreetMap marker & `flutter_map` terintegrasi. Adapter konfigurasi legacy system & API teruji (kredensial ter-hash). RouterOS MikroTik & FCM push masih berstatus placeholder/unconfigured. |
| **Security Controls** | **PASS** | RBAC, Multi-Tenant Isolation (termasuk fix BUG-01), IDOR, SQLi, Query Credential Blocking, Token Revocation, HMAC Webhook, Rate Limit, dan Redaction lulus test otomatis. |

---

## 2. Daftar Bug yang Ditemukan & Telah Diperbaiki di Phase 13
1. **BUG-01 (CRITICAL)**: Error pada endpoint Vendor untuk `IoTDeviceApiController` (import `App\Support\TenantContext` yang keliru & pemanggilan `$user->activeVendorId()`), `AnprRecognitionApiController` (`activeVendorId()`), dan hilangnya helper static `TenantContext::vendorId()`. **Sudah diperbaiki & diverifikasi test `test_02`**.
2. **BUG-02 (HIGH)**: Ketidakcocokan struktur respons `POST /api/v1/gates/{id}/commands` (`data` langsung berupa `GateCommandResource` di backend, sedangkan Desktop `GateService.ts` dan Mobile `gate_service.dart` membaca `data.command`). **Sudah diselaraskan & diverifikasi di PHPUnit, Vitest, dan Flutter test**.
3. **BUG-03 (MEDIUM)**: Firmware `CommandHandler.cpp` mengisi `expiresEpochSec = 0` / `currentEpochSec = 0` tanpa NTP karena endpoint polling perintah belum mengirim Unix epoch. **Sudah diperbaiki pada `GateCommandResource`, `IoTCommunicationApiController::commands()`, dan `CommandHandler.cpp`**.
4. **BUG-04 (MEDIUM)**: Ketidakcocokan nama key telemetri servo & sensor antara `DeviceStatusManager.cpp` (`sensor_state`, `servo_status`) dan `ControlCenterApiController::gates()` (`servo_state`, `sensor_status`). **Sudah diselaraskan dengan fallback bersih & diverifikasi**.

---

## 3. Daftar Fitur / Integrasi yang Masih Belum Selesai
1. **Google Mobile OAuth Endpoint (`POST /api/v1/auth/google/mobile`)** untuk Flutter Google Sign-In.
2. **FCM Push Notification** (project Firebase, `google-services.json`, dan endpoint registrasi token perangkat `POST /api/v1/notifications/devices`).
3. **WebSocket Real-Time Server (`laravel/reverb`)** (saat ini masih menggunakan polling interval 15 detik secara jujur).
4. **Uji Kompilasi & Lapangan Firmware ESP32-S3 CAM OV5640 + SG90 + ST7789 + Safety Sensor Sekunder**.
5. **Browser Full-Stack E2E (Playwright), Build Tauri Desktop Installer, Build Android Signed APK (akses jaringan Maven), dan Uji Live Payment Gateway + ANPR Provider**.

---

## 4. Kesiapan Menuju Deployment
**Status: READY WITH CONDITIONS (Siap Tahap Deployment & Staging Infrastructure Configuration)**  
Seluruh inti arsitektur backend Laravel, multi-tenant isolation, keamanan autentikasi/webhook, dan integrasi klien Desktop & Mobile berbasis REST API sudah konsisten dan lulus regresi penuh. Penyiapan lingkungan server production, SSL, database MySQL/Redis, queue/scheduler, build APK/Tauri di mesin berjaringan penuh, serta uji perangkat keras ESP32 di staging fisik menjadi fokus pada tahap deployment berikutnya (Phase 14).

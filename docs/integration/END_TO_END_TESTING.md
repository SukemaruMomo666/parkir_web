# NusaPark End-to-End Testing Report (Phase 13)

Dokumen ini memisahkan secara ketat antara **pengujian otomatis berbasis simulasi / API / widget test** dan **pengujian perangkat keras fisik**.

---

## 1. Automated Verification Results (Observed)

### A. Laravel Backend & API E2E Regression (`PHPUnit 12.5.45`, PHP `8.4.13`, SQLite `:memory:`)
Perintah eksekusi:
```powershell
php -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --testdox
```
- **Hasil Total**: **PASS — `OK (194 tests, 1556 assertions)`** (`53.74s`).
- **Suite Baru Phase 13** (`tests/Feature/Phase13EcosystemIntegrationTest.php`): **PASS — `6 tests, 128 assertions`**:
  1. `test_01_unified_auth_across_web_desktop_mobile_deactivation_and_revocation`: login satu akun lintas `client_type` (`web`, `desktop`, `flutter`), penolakan lintas vendor saat login (`403`), pencabutan token `logout` (`401`), token expired (`401`), penonaktifan akun (`403` API & redirect `/login` pada web), dan brute-force rate limit (`429`).
  2. `test_02_multi_tenant_isolation_across_web_desktop_mobile_and_api`: verifikasi fix **BUG-01** untuk Vendor A pada Control Center, IoT Devices, ANPR, Payments, dan Website Portal; pemblokiran akses Vendor B ke lokasi/gerbang/perangkat/remote-support Vendor A (`403`); pemblokiran Driver dari operasi vendor/admin (`403`) dan aset Driver lain (`404`); serta visibilitas lintas vendor Super Admin.
  3. `test_03_parking_lifecycle_dashboard_sync_and_strict_exit_sensor_completion`: simulasi aliran IoT `heartbeat` + `telemetry` (**BUG-04**), `vehicle-detected`, `anpr-result`, polling `/iot/devices/commands` (**BUG-03**), `acknowledge`, `result: executed`, `sensor-events: vehicle_passed`, sinkronisasi Overview KPI/Active Sessions/Website Dashboard, estimasi biaya Pricing Engine, `scan-ticket` (`402 payment_required`), pembayaran via HMAC webhook (`exit_authorized` BUKAN `completed`), dan konfirmasi final `vehicle_passed` (`completed` + slot `available` + notifikasi).
  4. `test_04_iot_command_expiry_replay_safety_interlock_and_manual_gate_contract`: verifikasi **BUG-02** (`POST /gates/{id}/commands` mengembalikan flat `GateCommandResource`), idempotent replay `acknowledge`, penolakan replay setelah `executed` (`409`), penolakan command expired (`409 COMMAND_EXPIRED`), dan safety interlock `CLOSE_GATE` saat `vehicle_present = true` (`409 VEHICLE_PRESENT_SAFETY_INTERLOCK`).
  5. `test_05_payment_gateway_edge_cases_and_webhook_security`: nominal mismatch (`422`), webhook `failed`, retry & webhook `paid`, duplicate webhook (`duplicate: true`), double-payment prevention (`409 DOUBLE_PAYMENT_BLOCKED`), dan session tidak valid (`422`).
  6. `test_06_security_controls_and_api_contract_consistency`: penolakan kredensial query string (`400`), penyimpanan aman input XSS dalam envelope JSON, serta struktur pagination/status envelope konsisten.
- **Suite Integrasi E2E Eksisting** (`tests/Feature/Phase13SystemIntegrationAndE2ETest.php`): **PASS — `6 tests`**, termasuk alur penuh reservasi → bayar webhook → `scan-reservation` → `scan-ticket` → exit `vehicle_passed`, serta simulasi kegagalan SG90 actuator, `iot:check-offline`, dan recovery heartbeat.

### B. Desktop Application (`Vitest v3.2.7` + `TypeScript / Vite 7.3.8`)
Perintah eksekusi (`cd desktop`): `npm run test` & `npm run build`:
- **Vitest**: **PASS — `1 file, 10 passed (10)`** (login secure storage, logout token revocation, 401 expired session, penolakan role Driver & guard read-only Teknisi, empty state tanpa dummy, device telemetry/commands, manual gate confirmation + pending queue, network error handling, ANPR inspection & correction, legacy integration config).
- **TypeScript + Vite Production Build**: **PASS** (`1627 modules transformed`, output bundle selesai dalam `5.28s`).
- **Tauri Rust Native Shell (`cargo` / desktop executable)**: Belum dijalankan build binary Rust/Tauri native installer pada host ini (`NOT TESTED`).

### C. Mobile Application (`Flutter 3.47.1` / `Dart 3.13.1`)
Perintah eksekusi (`cd mobile`): `flutter analyze` & `flutter test`:
- **Static Analysis (`flutter analyze`)**: **PASS — `No issues found!`**
- **Widget & Service Integration Tests (`flutter test`)**: **PASS — `7/7 tests passed!`** (`nusapark_mobile_test.dart` menguji Login/Logout/401/Role-based navigation/Gate confirmation & pending queue/Offline `SocketException` banner/API headers dengan `MockClient`).
- **Android Debug/Release APK & Live Emulator/Physical Device**: **BLOCKED / NOT TESTED** pada lingkungan sandbox/host saat ini (build Gradle sebelumnya gagal karena resolusi DNS offline ke `dl.google.com`).

---

## 2. Pengujian yang Bersifat Simulasi vs Perangkat Keras Fisik

| Komponen / Skenario | Metode Pengujian yang Dilakukan | Status |
|---|---|---|
| API Kontrak Backend, Multi-Tenant, Pricing, Payment Webhook, RBAC | Laravel Feature & Unit Tests (HTTP test client + SQLite in-memory) | **PASS (Simulasi API & DB)** |
| Desktop UI State, RBAC Guard, Gate Command Unwrap, Error Banner | Vitest + React Testing Library dengan mocked `fetch` | **PASS (Simulasi Frontend)** |
| Mobile UI State, Secure Storage Interface, Role Tabs, Gate Confirmation | Flutter Test + `http/testing.dart` `MockClient` + `InMemoryTokenStorage` | **PASS (Simulasi Widget/Client)** |
| Unit Test C++ Firmware (`firmware/esp32/test/test_command_handler.cpp`) | Tool `g++` & `pio` tidak terpasang pada host (`NOT FOUND`) | **NOT TESTED** |
| Hardware Fisik (ESP32-S3 CAM OV5640, Servo SG90, LCD ST7789, Sensor Magnetik) | Tidak ada perangkat fisik terhubung ke lingkungan eksekusi | **NOT TESTED / BLOCKED** |
| Browser E2E Full-Stack (Playwright) & Live Android Device E2E | Browser headless & emulator/device tidak dijalankan | **NOT TESTED** |

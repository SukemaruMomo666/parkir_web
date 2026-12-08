# NusaPark System Integration Architecture (Phase 13)

## 1. Centralized Backend & Single Source of Truth

Seluruh ekosistem NusaPark menggunakan **Laravel 13 (`c:\laragon\www\parkir_web`)** sebagai satu-satunya backend pusat dan pengelola database utama:

```text
┌─────────────────────────────┐
│ Website (Laravel Blade/TW)  │──┐
└─────────────────────────────┘  │  Session + Web Controllers / Services
┌─────────────────────────────┐  │
│ Desktop (Tauri 2 + React)   │──┼──▶  Laravel REST API (/api/v1/*)  ──▶ Single Main Database
└─────────────────────────────┘  │     - AuthenticateApiToken            (MySQL Prod / SQLite Test)
┌─────────────────────────────┐  │     - ResolveTenantContext
│ Mobile (Flutter Material 3) │──┤     - RequirePermission + Policies
└─────────────────────────────┘  │     - Business Engines (Pricing, Gate, Payment, Notification)
┌─────────────────────────────┐  │
│ ESP32-S3 CAM + SG90 + LCD   │──┘     - AuthenticateIoTDevice (X-Device-Id / X-Device-Secret)
└─────────────────────────────┘
```

**Invarians Utama:**
1. **Tidak ada database terpisah**: Website, Desktop, Mobile, dan ESP32 mengakses entitas data yang sama melalui Laravel. Desktop (`localStorage` non-token & OS keychain/secure store untuk token) dan Mobile (`FlutterSecureStorage`) hanya menyimpan state UI & Bearer token.
2. **Validasi bisnis & tarif terpusat**: Perhitungan biaya parkir dilakukan sepenuhnya oleh `App\Services\Parking\ParkingPricingEngine`; Mobile & Desktop hanya merender estimasi (`GET /api/v1/parking-sessions/{id}/estimate`) dan tagihan dari server.
3. **Pembayaran terverifikasi webhook backend**: `POST /api/v1/payments` selalu membuat attempt berstatus `pending`. Status `paid` hanya dapat diubah oleh `ParkingPaymentService::handleWebhook()` setelah verifikasi signature HMAC.
4. **Penyelesaian sesi parkir ketat di gerbang keluar**: Pembayaran lunas mengubah status sesi menjadi `exit_authorized` dan memicu perintah `OPEN_GATE`, tetapi status sesi hanya berpindah menjadi `completed` (dan slot dibebaskan menjadi `available`) setelah sensor gerbang keluar melaporkan `vehicle_passed` (`POST /api/v1/iot/gates/sensor-events`).

---

## 2. Sinkronisasi Dashboard & Transport Layer

- **Mekanisme Aktual Saat Ini**: **HTTP Polling** (interval `15` detik pada Desktop Control Center `usePolling` dan Mobile `NotificationService` / dashboard; ESP32 melakukan polling perintah gerbang via `GET /api/v1/iot/devices/commands`).
- **Metadata API**: Endpoint sinkronisasi (`/api/v1/control-center/overview`, `/api/v1/control-center/gates`, `/api/v1/notifications`, `/api/v1/reservations`, `/api/v1/parking/locations`) secara eksplisit menyertakan `meta.refresh_mode = "polling"` dan `meta.updated_at`.
- **WebSocket / Broadcasting**: `laravel/reverb` atau Pusher belum terpasang sebagai server WebSocket aktif pada konfigurasi saat ini, sehingga klaim arsitektur tetap dinyatakan secara jujur sebagai polling.

---

## 3. Perbaikan Bug Lintas Ekosistem yang Dilakukan di Phase 13

| ID | Lokasi | Masalah yang Ditemukan saat Audit | Perbaikan |
|---|---|---|---|
| **BUG-01** | `TenantContext.php`, `IoTDeviceApiController.php`, `AnprRecognitionApiController.php` | Namespace salah (`App\Support\TenantContext`), pemanggilan static `TenantContext::vendorId()` yang belum ada, serta pemanggilan `$user->activeVendorId()` (seharusnya `$user->resolvedVendorId()`) memicu Error 500 bagi akun Vendor saat membuka IoT Devices & ANPR Recognitions. | Menambahkan `TenantContext::vendorId()` static helper, memperbaiki namespace import di `IoTDeviceApiController`, dan menyelaraskan pemanggilan ke `$user->resolvedVendorId()`. |
| **BUG-02** | `GateService.ts`, `GateControlPage.tsx`, `gate_service.dart` | `POST /api/v1/gates/{id}/commands` mengembalikan flat `GateCommandResource` di key `data`, sedangkan Desktop & Mobile sebelumnya membaca nested `data.command.*`. | Menyelaraskan unwrapping di `GateService.ts`, `GateControlPage.tsx`, `gate_service.dart`, beserta unit test Vitest & Flutter. |
| **BUG-03** | `GateCommandResource.php`, `IoTCommunicationApiController.php`, `CommandHandler.cpp` | Firmware `CommandHandler.cpp` mengisi `expiresEpochSec = 0` dan `currentEpochSec = 0` karena belum ada epoch server pada payload polling perintah. | Menambahkan `expires_at_epoch` pada `GateCommandResource`, `meta.server_epoch` pada `/iot/devices/commands`, dan memperbarui `CommandHandler.cpp` agar melakukan validasi masa berlaku berbasis epoch server. |
| **BUG-04** | `ControlCenterApiController::gates()` | `DeviceStatusManager.cpp` mengirim `sensor_state` dan `payload.servo_status`, namun `ControlCenterApiController` membaca `servo_state` dan `sensor_status`. | Menyelaraskan fallback pembacaan telemetri pada `ControlCenterApiController::gates()` untuk mendukung `servo_status`, `servo_state`, dan `sensor_state`. |

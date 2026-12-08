# NusaPark ESP32 Firmware Setup & Modular Structure

Kode firmware ESP32-S3 tersedia secara modular di `firmware/esp32/` berbasis PlatformIO (`arduino` framework).

## 1. Struktur Modul (`firmware/esp32/`)

- `platformio.ini` — Target board `esp32-s3-devkitc-1`, `espressif32@^6.9.0`, serta library:
  - `bblanchon/ArduinoJson@^7.2.0`
  - `madhephaestus/ESP32Servo@^3.0.5`
  - `bodmer/TFT_eSPI@^2.5.43`
- `include/device_config.example.h` — Template konfigurasi lokal (disalin menjadi `include/device_config.h` yang tercantum di `.gitignore`).
- Modul terpisah (`include/` & `src/`):
  - `WiFiManager` — Koneksi WiFi & auto-reconnect.
  - `DeviceAuthentication` — Validasi konfigurasi `X-Device-Id` & `X-Device-Secret`.
  - `ApiClient` — HTTP GET/POST dengan header autentikasi & timeout komunikasi.
  - `CameraManager` — Wrapper inisialisasi & snapshot kamera OV5640 (membutuhkan binding pin PCB aktual).
  - `ServoController` — Kontrol palang SG90 dengan safety interlock `vehiclePresent`.
  - `LcdManager` — Antarmuka tampilan status & QR pembayaran pada ST7789.
  - `QRScannerManager` — Pembacaan UART modul QR scanner.
  - `MagneticSensorManager` — Pembacaan deteksi kendaraan & transisi arrived/passed.
  - `CommandHandler` & `CommandGuard` — Polling `/iot/devices/commands`, validasi `gate_id`, penolakan duplikat & expired, eksekusi terkelola, serta kirim `/acknowledge` & `/result`.
  - `DeviceStatusManager` — Pengiriman berkala `/iot/devices/heartbeat` dan `/iot/devices/telemetry`.

## 2. Langkah Menyiapkan Firmware Secara Lokal

1. Salin `firmware/esp32/include/device_config.example.h` ke `firmware/esp32/include/device_config.h`.
2. Isi `NUSAPARK_WIFI_SSID`, `NUSAPARK_WIFI_PASSWORD`, `NUSAPARK_SERVER_BASE_URL`, `NUSAPARK_DEVICE_ID`, `NUSAPARK_DEVICE_SECRET` (dari hasil registrasi API/portal), dan `NUSAPARK_GATE_ID`.
3. Periksa skema rangkaian PCB Anda sebelum mengisi konstanta pin `PIN_*` (`-1` menonaktifkan GPIO agar aman sampai pin diverifikasi).
4. **Jangan pernah meng-commit `device_config.h`** atau kredensial asli ke Git.
5. Build/upload menggunakan PlatformIO CLI bila toolchain terpasang:
   - `cd firmware/esp32 && pio run`
   - Unit test logika `CommandGuard` (`firmware/esp32/test/test_command_handler.cpp`): `pio test -e native_unit_test`

> Catatan Status Pengujian: Pada lingkungan host pengembangan saat ini tidak terdapat toolchain PlatformIO/C++ maupun perangkat keras ESP32 fisik terpasang; seluruh komunikasi API dan alur perintah diverifikasi melalui suite integrasi backend Laravel (`Phase7GateControlAndEsp32Test`).

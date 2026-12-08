# NusaPark ESP32 Hardware Configuration Guide

Dokumen ini mendefinisikan parameter konfigurasi hardware untuk firmware `firmware/esp32/`.

## 1. Aturan Pin GPIO (Tanpa Asumsi Rangkaian)

Seluruh pin di `firmware/esp32/include/device_config.example.h` bernilai default `-1` (`UNCONFIGURED`) sampai teknisi memverifikasi diagram rangkaian fisik aktual.
- Nilai `-1` membuat modul (`ServoController`, `MagneticSensorManager`, `QRScannerManager`) tidak menempel ke GPIO acak agar mencegah short-circuit saat boot.

| Konstanta Konfigurasi | Komponen | Catatan Verifikasi Fisik |
| --- | --- | --- |
| `PIN_SERVO_SG90` | Motor Servo SG90 | Pin PWM-capable; pastikan suplai 5V terpisah dengan ground bersama ESP32 |
| `PIN_MAGNETIC_SENSOR` | Sensor Magnetik / Loop | Input digital deteksi kendaraan (periksa level logika 3.3V-safe melalui optocoupler/divider bila modul 5V) |
| `PIN_QR_RX`, `PIN_QR_TX` | QR Scanner Module (UART2) | Konfirmasi level tegangan UART TTL 3.3V & baud rate (default 9600) |
| `PIN_LCD_*` (`MOSI`, `SCLK`, `CS`, `DC`, `RST`, `BLK`) | LCD ST7789 (SPI) | Sesuaikan juga `User_Setup.h` pada library `TFT_eSPI` |
| OV5640 Camera Pins | ESP32-S3 CAM OV5640 | Ikat `camera_config_t` pada `CameraManager.cpp` sesuai varian board ESP32-S3 CAM |

## 2. Parameter Kalibrasi & Jaringan

| Konstanta | Default | Deskripsi |
| --- | --- | --- |
| `NUSAPARK_SERVER_BASE_URL` | - | URL basis API v1 (`https://<host>/api/v1`) |
| `NUSAPARK_DEVICE_ID` | - | Identifier dari `device_credentials.identifier` |
| `NUSAPARK_DEVICE_SECRET` | - | One-time secret dari registrasi / rotasi perangkat |
| `NUSAPARK_GATE_ID` | `0` | ID `parking_gates.id` yang terhubung |
| `SERVO_ANGLE_CLOSED` / `OPEN` | `0` / `90` | Kalibrasi sudut mekanik palang agar tidak membebani motor |
| `NUSAPARK_HEARTBEAT_INTERVAL_MS` | `30000` | Interval heartbeat (30 detik) |
| `NUSAPARK_COMMAND_POLL_INTERVAL_MS` | `2000` | Interval polling command (2 detik) |
| `NUSAPARK_HTTP_TIMEOUT_MS` | `5000` | Timeout koneksi HTTP klien |
| `NUSAPARK_SENSOR_PASS_TIMEOUT_MS` | `45000` | Batas tunggu kendaraan melewati lintasan sebelum `sensor_timeout_recovery` |

# IoT Edge & ESP32-S3 CAM Production Guide (Phase 14)

## Current Status: **NOT TESTED ON PHYSICAL HARDWARE**
All backend IoT & ANPR endpoints (`auth.device`, `/api/v1/iot/devices/*`, `/api/v1/iot/gates/*`, offline watchdog `iot:check-offline`) pass automated simulation tests in PHPUnit. Physical flashing, Wi-Fi stability, OV5640 optical plate capture lighting, SG90 gate actuator timing, and ST7789 LCD rendering have **NOT TESTED** in this local software sandbox.

## Production Firmware Provisioning (`firmware/`)
1. Flash ESP32-S3 CAM units with TLS root CA matching your production HTTPS domain (never send `X-Device-Id` / `X-Device-Secret` over plaintext HTTP or URL query strings).
2. Register each device cleanly through `/vendor/iot-devices` (`IoTDeviceManagementService::registerDevice()`), record the generated `identifier` and `secret_plaintext` once into device NVS flash, and link to `parking_gates.associated_device_id`.
3. Configure heartbeat interval <= `45s` (`IOT_HEARTBEAT_TIMEOUT_SECONDS=90`) and ensure cron runs `php artisan iot:check-offline` every minute (`routes/console.php`).
4. Validate `OPEN_GATE` command polling, acknowledgement (`/acknowledge`), result reporting (`/result`), and ultrasonic/magnetic loop sensor events on-site prior to public lane opening.

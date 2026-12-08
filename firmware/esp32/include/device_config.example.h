#pragma once

/**
 * NusaPark ESP32-S3 Gate Controller Configuration Template
 *
 * INSTRUCTIONS:
 * 1. Copy this file to `include/device_config.h` (which is git-ignored).
 * 2. Replace ALL credential placeholders with your provisioned device values.
 * 3. NEVER hardcode or guess GPIO pins without checking your actual PCB / wiring schematic.
 *    Pin value `-1` means UNCONFIGURED and safely disables direct GPIO attachment until verified.
 */

// WiFi Network
#define NUSAPARK_WIFI_SSID            "CHANGE_ME_WIFI_SSID"
#define NUSAPARK_WIFI_PASSWORD        "CHANGE_ME_WIFI_PASSWORD"

// NusaPark Laravel Backend
#define NUSAPARK_SERVER_BASE_URL      "https://api.nusapark.example.com/api/v1"
// Paste production Root CA PEM (e.g., Let's Encrypt ISRG Root X1) for HTTPS server verification:
#define NUSAPARK_ROOT_CA_PEM          ""
#define NUSAPARK_DEVICE_ID            "CHANGE_ME_DEVICE_IDENTIFIER"
#define NUSAPARK_DEVICE_SECRET        "CHANGE_ME_ONE_TIME_SECRET"
#define NUSAPARK_GATE_ID              0
#define NUSAPARK_FIRMWARE_VERSION     "0.7.0-dev"

// Timing & Safety Intervals (milliseconds)
#define NUSAPARK_HEARTBEAT_INTERVAL_MS        30000UL
#define NUSAPARK_COMMAND_POLL_INTERVAL_MS     2000UL
#define NUSAPARK_HTTP_TIMEOUT_MS              5000UL
#define NUSAPARK_SENSOR_PASS_TIMEOUT_MS       45000UL
#define NUSAPARK_AUTO_CLOSE_DELAY_MS          5000UL

// Hardware GPIO Mapping (VERIFY AGAINST ACTUAL SCHEMATIC; -1 = UNCONFIGURED)
#define PIN_SERVO_SG90                -1   // VERIFY AGAINST ACTUAL WIRING (PWM capable pin)
#define PIN_MAGNETIC_SENSOR           -1   // VERIFY AGAINST ACTUAL WIRING (Digital input / loop)
#define PIN_QR_RX                     -1   // VERIFY AGAINST ACTUAL WIRING (UART RX for QR scanner)
#define PIN_QR_TX                     -1   // VERIFY AGAINST ACTUAL WIRING (UART TX for QR scanner)
#define PIN_LCD_MOSI                  -1   // VERIFY AGAINST ACTUAL WIRING (ST7789 SPI MOSI)
#define PIN_LCD_SCLK                  -1   // VERIFY AGAINST ACTUAL WIRING (ST7789 SPI SCLK)
#define PIN_LCD_CS                    -1   // VERIFY AGAINST ACTUAL WIRING (ST7789 SPI CS)
#define PIN_LCD_DC                    -1   // VERIFY AGAINST ACTUAL WIRING (ST7789 DC)
#define PIN_LCD_RST                   -1   // VERIFY AGAINST ACTUAL WIRING (ST7789 RST)
#define PIN_LCD_BLK                   -1   // VERIFY AGAINST ACTUAL WIRING (ST7789 Backlight)

// Servo Angle Calibration (degrees — verify mechanical stop limits before power-on)
#define SERVO_ANGLE_CLOSED            0
#define SERVO_ANGLE_OPEN              90

#include <Arduino.h>
#include <WiFi.h>
#include <WebServer.h>
#include <HTTPClient.h>
#include <SPI.h>
#include <Adafruit_GFX.h>
#include <Adafruit_ST7789.h>
#include <ESP32Servo.h>
#include <qrcode.h>
#include "esp_camera.h"
#include "esp_heap_caps.h"

// =====================================================
// 1. LCD ST7789
// =====================================================

#define TFT_SCLK  1
#define TFT_MOSI  2
#define TFT_RST   47
#define TFT_DC    21
#define TFT_CS    -1

SPIClass lcdSPI(FSPI);
Adafruit_ST7789 tft(&lcdSPI, TFT_CS, TFT_DC, TFT_RST);

// =====================================================
// 2. SERVO DAN SENSOR MAGNETIK
// =====================================================

#define SERVO_PIN 14
#define HALL_PIN  48

#define SENSOR_ACTIVE LOW

// Servo sudut standar (0 derajat = tutup, 90 derajat = buka).
// Jika arah terbalik secara fisik, tukar nilai 0 dan 90.
#define SERVO_CLOSE_ANGLE 0
#define SERVO_OPEN_ANGLE  90

Servo gateServo;

bool gateIsOpen = false;
bool cameraReady = false;
bool sensorDetected = false;
bool vehicleEnteredUnderGate = false;

unsigned long lastCameraTest = 0;
unsigned long lastSensorCheck = 0;
unsigned long lastCommandPoll = 0;

void openGate();
void closeGate();

// =====================================================
// 2A. KONEKSI WIFI, WEB API LOKAL & LARAVEL BACKEND
// =====================================================

// GANTI dengan nama dan password Wi-Fi yang sama dengan laptop.
const char* WIFI_SSID = "TAU GUA";
const char* WIFI_PASSWORD = "DWA123456";

// GANTI dengan IP laptop (jalankan `ipconfig` di Windows) & Device Token dari Dashboard/API.
// Contoh: "http://192.168.1.15:8000/api/v1"
const char* LARAVEL_API_BASE = "http://192.168.1.15:8000/api/v1";
const char* DEVICE_TOKEN     = "ISI_DEVICE_TOKEN_DARI_LARAVEL";
const int   LOCATION_ID      = 1;
const int   GATE_ID          = 1;

WebServer deviceServer(80);

bool hasLaravelConfig() {
  return String(DEVICE_TOKEN) != "ISI_DEVICE_TOKEN_DARI_LARAVEL" && String(DEVICE_TOKEN).length() > 10;
}

void sendSensorEventToLaravel(const char* eventType, bool vehiclePresent) {
  if (WiFi.status() != WL_CONNECTED || !hasLaravelConfig()) return;

  HTTPClient http;
  String url = String(LARAVEL_API_BASE) + "/iot/gates/sensor-events";
  http.begin(url);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");
  http.addHeader("Authorization", String("Bearer ") + DEVICE_TOKEN);
  http.setTimeout(4000);

  String body = "{";
  body += "\"gate_id\":" + String(GATE_ID) + ",";
  body += "\"event_type\":\"" + String(eventType) + "\",";
  body += "\"vehicle_present\":" + String(vehiclePresent ? "true" : "false");
  body += "}";

  int code = http.POST(body);
  Serial.printf("[LARAVEL] Sensor event (%s) -> HTTP %d\n", eventType, code);
  http.end();
}

void reportCommandResultToLaravel(long commandId, bool success) {
  if (WiFi.status() != WL_CONNECTED || !hasLaravelConfig() || commandId <= 0) return;

  HTTPClient http;
  String url = String(LARAVEL_API_BASE) + "/iot/devices/commands/" + String(commandId) + "/result";
  http.begin(url);
  http.addHeader("Content-Type", "application/json");
  http.addHeader("Accept", "application/json");
  http.addHeader("Authorization", String("Bearer ") + DEVICE_TOKEN);
  http.setTimeout(4000);

  String body = success
    ? "{\"status\":\"executed\",\"barrier_state\":\"open\"}"
    : "{\"status\":\"failed\",\"error_message\":\"Servo execution failed\"}";

  int code = http.POST(body);
  Serial.printf("[LARAVEL] Command #%ld result -> HTTP %d\n", commandId, code);
  http.end();
}

void pollLaravelCommands() {
  if (WiFi.status() != WL_CONNECTED || !hasLaravelConfig()) return;

  HTTPClient http;
  String url = String(LARAVEL_API_BASE) + "/iot/devices/commands";
  http.begin(url);
  http.addHeader("Accept", "application/json");
  http.addHeader("Authorization", String("Bearer ") + DEVICE_TOKEN);
  http.setTimeout(4000);

  int code = http.GET();
  if (code == 200) {
    String payload = http.getString();
    // Cek perintah open_gate / close_gate pertama di JSON
    int idPos = payload.indexOf("\"id\":");
    if (idPos >= 0) {
      long cmdId = payload.substring(idPos + 5).toInt();
      if (payload.indexOf("\"open_gate\"") >= 0) {
        Serial.printf("[LARAVEL] Executing OPEN_GATE (cmd #%ld)\n", cmdId);
        openGate();
        reportCommandResultToLaravel(cmdId, true);
      } else if (payload.indexOf("\"close_gate\"") >= 0) {
        Serial.printf("[LARAVEL] Executing CLOSE_GATE (cmd #%ld)\n", cmdId);
        closeGate();
        reportCommandResultToLaravel(cmdId, true);
      }
    }
  }
  http.end();
}

void sendDeviceStatus() {
  String json = "{";
  json += "\"online\":true,";
  json += "\"camera_ready\":" + String(cameraReady ? "true" : "false") + ",";
  json += "\"gate_open\":" + String(gateIsOpen ? "true" : "false") + ",";
  json += "\"magnet_detected\":" + String(sensorDetected ? "true" : "false") + ",";
  json += "\"ip\":\"" + WiFi.localIP().toString() + "\",";
  json += "\"rssi\":" + String(WiFi.RSSI());
  json += "}";
  deviceServer.send(200, "application/json", json);
}

void handleCameraCapture() {
  if (!cameraReady) {
    deviceServer.send(503, "text/plain", "Camera not ready");
    return;
  }

  camera_fb_t *fb = esp_camera_fb_get();
  if (!fb) {
    deviceServer.send(503, "text/plain", "Camera capture failed");
    return;
  }

  WiFiClient client = deviceServer.client();
  deviceServer.sendHeader("Cache-Control", "no-store, no-cache, must-revalidate");
  deviceServer.sendHeader("Access-Control-Allow-Origin", "*");
  deviceServer.setContentLength(fb->len);
  deviceServer.send(200, "image/jpeg", "");
  client.write(fb->buf, fb->len);
  esp_camera_fb_return(fb);
}

void initDeviceWebServer() {
  deviceServer.on("/api/status", HTTP_GET, sendDeviceStatus);

  deviceServer.on("/api/gate/open", HTTP_POST, []() {
    openGate();
    sendDeviceStatus();
  });

  deviceServer.on("/api/gate/close", HTTP_POST, []() {
    closeGate();
    sendDeviceStatus();
  });

  deviceServer.on("/camera/capture", HTTP_GET, handleCameraCapture);

  deviceServer.on("/", HTTP_GET, []() {
    deviceServer.send(200, "text/plain", "NusaPark ESP32 Device API is running");
  });

  deviceServer.begin();
  Serial.println("[WEB] Device API started on port 80");
}

void connectWiFi() {
  Serial.println("[WIFI] Connecting...");
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  unsigned long started = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - started < 20000) {
    delay(500);
    Serial.print(".");
  }

  if (WiFi.status() == WL_CONNECTED) {
    Serial.println();
    Serial.println("[WIFI] CONNECTED");
    Serial.print("[WIFI] IP ADDRESS: ");
    Serial.println(WiFi.localIP());
    initDeviceWebServer();
  } else {
    Serial.println();
    Serial.println("[WIFI] FAILED - check SSID/password");
  }
}

// =====================================================
// 3. PIN KAMERA OV5640
// =====================================================

#define CAM_PIN_PWDN   -1
#define CAM_PIN_RESET  -1
#define CAM_PIN_XCLK   15
#define CAM_PIN_SIOD   4
#define CAM_PIN_SIOC   5

#define CAM_PIN_Y9     16
#define CAM_PIN_Y8     17
#define CAM_PIN_Y7     18
#define CAM_PIN_Y6     12
#define CAM_PIN_Y5     10
#define CAM_PIN_Y4     8
#define CAM_PIN_Y3     9
#define CAM_PIN_Y2     11

#define CAM_PIN_VSYNC  6
#define CAM_PIN_HREF   7
#define CAM_PIN_PCLK   13

// =====================================================
// 4. LCD HEADER
// =====================================================

void showHeader() {
  tft.fillScreen(ST77XX_BLACK);

  tft.setTextColor(ST77XX_CYAN);
  tft.setTextSize(2);
  tft.setCursor(10, 8);
  tft.println("NUSA PARK");

  tft.drawFastHLine(10, 34, 220, ST77XX_WHITE);
}

// =====================================================
// 5. LCD STATUS
// =====================================================

void showStatus(
  const char* name,
  const char* status,
  uint16_t color,
  int y
) {
  tft.fillRect(5, y, 230, 22, ST77XX_BLACK);

  tft.setTextSize(1);
  tft.setTextColor(ST77XX_WHITE);
  tft.setCursor(10, y + 6);
  tft.print(name);

  tft.setTextColor(color);
  tft.setCursor(125, y + 6);
  tft.print(status);
}

// =====================================================
// 6. UPDATE LCD (QR CODE SAAT IDLE / STATUS SAAT GATE BUKA)
// =====================================================

void drawGateQRCode() {
  String qrText = "NUSAPARK:GATE:" + String(LOCATION_ID) + ":" + String(GATE_ID);

  QRCode qrcode;
  uint8_t qrcodeData[qrcode_getBufferSize(3)];
  qrcode_initText(&qrcode, qrcodeData, 3, ECC_LOW, qrText.c_str());

  int scale = 5; // 29x29 modules * 5 = 145px
  int qrSize = qrcode.size * scale;
  int pad = 8;
  int boxSize = qrSize + (pad * 2);
  int startX = (240 - boxSize) / 2;
  int startY = 42;

  // Kotak putih agar kamera HP mudah membaca QR
  tft.fillRoundRect(startX, startY, boxSize, boxSize, 8, ST77XX_WHITE);

  int offsetX = startX + pad;
  int offsetY = startY + pad;
  for (uint8_t y = 0; y < qrcode.size; y++) {
    for (uint8_t x = 0; x < qrcode.size; x++) {
      if (qrcode_getModule(&qrcode, x, y)) {
        tft.fillRect(offsetX + x * scale, offsetY + y * scale, scale, scale, ST77XX_BLACK);
      }
    }
  }

  tft.setTextColor(ST77XX_CYAN);
  tft.setTextSize(1);
  tft.setCursor(44, startY + boxSize + 10);
  tft.println("SCAN QR UNTUK MASUK");

  tft.setTextColor(ST77XX_WHITE);
  tft.setCursor(46, startY + boxSize + 24);
  tft.printf("LOC #%d  |  GATE #%d", LOCATION_ID, GATE_ID);
}

void updateLCD() {
  showHeader();

  if (gateIsOpen) {
    tft.fillRoundRect(16, 56, 208, 92, 12, ST77XX_GREEN);
    tft.setTextColor(ST77XX_BLACK);
    tft.setTextSize(2);
    tft.setCursor(32, 76);
    tft.println("PALANG TERBUKA");
    tft.setTextSize(1);
    tft.setCursor(52, 108);
    tft.println("SILAKAN MASUK (90 DEG)");

    showStatus(
      "MAGNET SENSOR",
      sensorDetected ? "KENDARAAN LEWAT" : "MENUNGGU LEWAT",
      ST77XX_YELLOW,
      168
    );
    return;
  }

  drawGateQRCode();
}

// =====================================================
// 7. INISIALISASI LCD
// =====================================================

void initLCD() {
  Serial.println("[LCD] Initializing...");

  lcdSPI.begin(TFT_SCLK, -1, TFT_MOSI, TFT_CS);

  tft.init(240, 240, SPI_MODE3);
  tft.setRotation(0);
  tft.fillScreen(ST77XX_BLACK);

  Serial.println("[LCD] READY");

  updateLCD();
}

// =====================================================
// 8. INISIALISASI SERVO
// =====================================================

void initServo() {
  Serial.println("[SERVO] Initializing...");

  gateServo.setPeriodHertz(50);
  gateServo.attach(SERVO_PIN, 500, 2400);

  if (!gateServo.attached()) {
    Serial.println("[SERVO] ERROR: attach gagal!");
    gateIsOpen = false;
    return;
  }

  gateServo.write(SERVO_CLOSE_ANGLE);
  gateIsOpen = false;

  delay(500);

  Serial.printf("[SERVO] READY pada GPIO %d\n", SERVO_PIN);
  Serial.printf("[SERVO] Sudut awal: %d derajat\n", SERVO_CLOSE_ANGLE);
}

// =====================================================
// 9. BUKA PALANG (90 DERAJAT)
// =====================================================

void openGate() {
  if (!gateServo.attached()) {
    Serial.println("[GATE] ERROR: SERVO BELUM TERHUBUNG!");
    return;
  }

  Serial.println("[GATE] OPENING (90 derajat)...");

  gateServo.write(SERVO_OPEN_ANGLE);
  delay(400);

  gateIsOpen = true;
  vehicleEnteredUnderGate = sensorDetected;
  updateLCD();

  Serial.println("[GATE] OPEN (90 derajat)");
}

// =====================================================
// 10. TUTUP PALANG (0 DERAJAT)
// =====================================================

void closeGate() {
  if (!gateServo.attached()) {
    Serial.println("[GATE] ERROR: SERVO BELUM TERHUBUNG!");
    return;
  }

  Serial.println("[GATE] CLOSING (0 derajat)...");

  gateServo.write(SERVO_CLOSE_ANGLE);
  delay(400);

  gateIsOpen = false;
  vehicleEnteredUnderGate = false;
  updateLCD();

  Serial.println("[GATE] CLOSED (0 derajat)");
}

// =====================================================
// 11. INISIALISASI SENSOR MAGNETIK
// =====================================================

void initHallSensor() {
  Serial.println("[SENSOR] Initializing...");
  pinMode(HALL_PIN, INPUT_PULLUP);
  sensorDetected = (digitalRead(HALL_PIN) == SENSOR_ACTIVE);
  Serial.println("[SENSOR] READY");
}

// =====================================================
// 12. BACA SENSOR MAGNETIK & AUTO-CLOSE PALANG
// =====================================================

void readHallSensor() {
  bool currentState = (digitalRead(HALL_PIN) == SENSOR_ACTIVE);

  if (currentState != sensorDetected) {
    sensorDetected = currentState;

    if (sensorDetected) {
      Serial.println("[SENSOR] MAGNET DETECTED");
      if (gateIsOpen) {
        vehicleEnteredUnderGate = true;
      }
      sendSensorEventToLaravel("vehicle_arrived", true);
    } else {
      Serial.println("[SENSOR] MAGNET CLEARED");
      // Kendaraan sudah melewati palang (DETECTED -> CLEAR): tutup otomatis ke 0 derajat
      if (gateIsOpen && vehicleEnteredUnderGate) {
        Serial.println("[GATE] AUTO-CLOSE setelah kendaraan lewat!");
        closeGate();
        sendSensorEventToLaravel("vehicle_passed", false);
        return;
      }
    }

    updateLCD();
  }
}

// =====================================================
// 13. INISIALISASI KAMERA OV5640
// =====================================================

bool initCamera() {
  Serial.println();
  Serial.println("[CAMERA] INITIALIZING OV5640");
  Serial.println("[MEMORY] Checking PSRAM...");

  if (!psramFound()) {
    Serial.println("[MEMORY] ERROR: PSRAM NOT FOUND!");
    Serial.printf("[MEMORY] Free heap: %u bytes\n", ESP.getFreeHeap());
    return false;
  }

  camera_config_t config = {};
  config.ledc_channel = LEDC_CHANNEL_0;
  config.ledc_timer = LEDC_TIMER_0;
  config.pin_d0 = CAM_PIN_Y2;
  config.pin_d1 = CAM_PIN_Y3;
  config.pin_d2 = CAM_PIN_Y4;
  config.pin_d3 = CAM_PIN_Y5;
  config.pin_d4 = CAM_PIN_Y6;
  config.pin_d5 = CAM_PIN_Y7;
  config.pin_d6 = CAM_PIN_Y8;
  config.pin_d7 = CAM_PIN_Y9;
  config.pin_xclk = CAM_PIN_XCLK;
  config.pin_pclk = CAM_PIN_PCLK;
  config.pin_vsync = CAM_PIN_VSYNC;
  config.pin_href = CAM_PIN_HREF;
  config.pin_sccb_sda = CAM_PIN_SIOD;
  config.pin_sccb_scl = CAM_PIN_SIOC;
  config.pin_pwdn = CAM_PIN_PWDN;
  config.pin_reset = CAM_PIN_RESET;
  config.xclk_freq_hz = 10000000;
  config.pixel_format = PIXFORMAT_JPEG;
  config.frame_size = FRAMESIZE_QQVGA;
  config.jpeg_quality = 20;
  config.fb_count = 1;
  config.fb_location = CAMERA_FB_IN_PSRAM;
  config.grab_mode = CAMERA_GRAB_WHEN_EMPTY;

  esp_err_t result = esp_camera_init(&config);
  if (result != ESP_OK) {
    Serial.printf("[CAMERA] INIT FAILED: 0x%x\n", result);
    return false;
  }

  sensor_t *sensor = esp_camera_sensor_get();
  if (sensor != nullptr) {
    sensor->set_framesize(sensor, FRAMESIZE_QQVGA);
  }

  Serial.println("[CAMERA] INITIALIZATION SUCCESS!");
  return true;
}

// =====================================================
// 14. TES PENGAMBILAN GAMBAR
// =====================================================

void testCameraCapture() {
  if (!cameraReady) {
    Serial.println("[CAMERA] NOT READY");
    return;
  }

  camera_fb_t *fb = esp_camera_fb_get();
  if (fb == nullptr) {
    Serial.println("[CAMERA] CAPTURE FAILED");
    return;
  }

  Serial.printf("[CAMERA] CAPTURE SUCCESS (%u bytes)\n", (unsigned int)fb->len);
  esp_camera_fb_return(fb);
}

// =====================================================
// 15. SERIAL COMMAND
// =====================================================

void processSerialCommand() {
  while (Serial.available() > 0) {
    char command = Serial.read();
    if (command == '\r' || command == '\n' || command == ' ') continue;

    switch (command) {
      case 'O': case 'o': case '1': openGate(); break;
      case 'C': case 'c': case '0': closeGate(); break;
      case 'P': case 'p': testCameraCapture(); break;
      case 'S': case 's': readHallSensor(); updateLCD(); break;
      default:
        Serial.println("[SERIAL] Gunakan O/1=buka, C/0=tutup, P=kamera, S=sensor.");
        break;
    }
  }
}

// =====================================================
// 16. SETUP
// =====================================================

void setup() {
  Serial.begin(115200);
  delay(1500);

  Serial.println("================================");
  Serial.println("       NUSA PARK DEVICE TEST");
  Serial.println("================================");

  initLCD();
  initServo();
  initHallSensor();
  cameraReady = initCamera();
  connectWiFi();

  updateLCD();
}

// =====================================================
// 17. LOOP
// =====================================================

void loop() {
  if (WiFi.status() == WL_CONNECTED) {
    deviceServer.handleClient();

    // Poll perintah dari Laravel setiap 2 detik
    if (millis() - lastCommandPoll >= 2000) {
      lastCommandPoll = millis();
      pollLaravelCommands();
    }
  }

  processSerialCommand();

  // Periksa sensor setiap 100 ms
  if (millis() - lastSensorCheck >= 100) {
    lastSensorCheck = millis();
    readHallSensor();
  }

  // Tes kamera setiap 15 detik
  if (cameraReady && millis() - lastCameraTest >= 15000) {
    lastCameraTest = millis();
    testCameraCapture();
  }

  delay(10);
}

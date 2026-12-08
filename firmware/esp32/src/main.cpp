#include <Arduino.h>
#include <ArduinoJson.h>

#if __has_include("device_config.h")
#include "device_config.h"
#else
#include "device_config.example.h"
#endif

#include "WiFiManager.h"
#include "DeviceAuthentication.h"
#include "ApiClient.h"
#include "CameraManager.h"
#include "ServoController.h"
#include "LcdManager.h"
#include "QRScannerManager.h"
#include "MagneticSensorManager.h"
#include "CommandHandler.h"
#include "DeviceStatusManager.h"

WiFiManager wifiMgr(NUSAPARK_WIFI_SSID, NUSAPARK_WIFI_PASSWORD);
DeviceAuthentication devAuth(NUSAPARK_DEVICE_ID, NUSAPARK_DEVICE_SECRET);
ApiClient apiClient(NUSAPARK_SERVER_BASE_URL, devAuth, NUSAPARK_HTTP_TIMEOUT_MS);
CameraManager cameraMgr;
ServoController servoCtrl(PIN_SERVO_SG90, SERVO_ANGLE_CLOSED, SERVO_ANGLE_OPEN);
LcdManager lcdMgr;
QRScannerManager qrMgr(PIN_QR_RX, PIN_QR_TX);
MagneticSensorManager sensorMgr(PIN_MAGNETIC_SENSOR);
CommandHandler cmdHandler(NUSAPARK_GATE_ID, apiClient, servoCtrl, lcdMgr, sensorMgr);
DeviceStatusManager statusMgr(
    NUSAPARK_FIRMWARE_VERSION, apiClient, wifiMgr, servoCtrl, sensorMgr, cameraMgr, qrMgr, lcdMgr
);

unsigned long lastHeartbeatAt = 0;
unsigned long lastPollAt = 0;
unsigned long gateOpenedAt = 0;
bool gateAwaitingPassage = false;

static void sendSensorEvent(const char* eventType, bool vehiclePresent) {
    JsonDocument doc;
    doc["gate_id"] = NUSAPARK_GATE_ID;
    doc["event_type"] = eventType;
    doc["vehicle_present"] = vehiclePresent;
    String body;
    serializeJson(doc, body);
    apiClient.postJson("/iot/gates/sensor-events", body);
}

void setup() {
    Serial.begin(115200);
    lcdMgr.begin();
    servoCtrl.begin();
    sensorMgr.begin();
    qrMgr.begin();
    cameraMgr.begin();

    if (!devAuth.isConfigured()) {
        lcdMgr.showMessage("NusaPark", "CREDENTIAL ERR", "SET device_config.h");
        return;
    }

    if (wifiMgr.begin()) {
        statusMgr.sendHeartbeat();
        lcdMgr.showMessage("NusaPark", "ONLINE", "SIAP OPERASIONAL");
    } else {
        // Offline safe behavior: do NOT open gate without backend validation
        lcdMgr.showMessage("NusaPark", "OFFLINE SAFE", "HUBUNGI OPERATOR");
    }
}

void loop() {
    unsigned long nowMs = millis();

    if (!wifiMgr.ensureConnected()) {
        // Offline recovery & safe hold
        delay(1000);
        return;
    }

    if (nowMs - lastHeartbeatAt >= NUSAPARK_HEARTBEAT_INTERVAL_MS) {
        lastHeartbeatAt = nowMs;
        statusMgr.sendHeartbeat();
    }

    if (nowMs - lastPollAt >= NUSAPARK_COMMAND_POLL_INTERVAL_MS) {
        lastPollAt = nowMs;
        bool wasOpen = servoCtrl.isOpen();
        cmdHandler.pollAndProcess();
        if (!wasOpen && servoCtrl.isOpen()) {
            gateAwaitingPassage = true;
            gateOpenedAt = nowMs;
        }
    }

    // Check QR scanner on exit lane
    String qrToken;
    if (qrMgr.readToken(qrToken)) {
        JsonDocument doc;
        doc["gate_id"] = NUSAPARK_GATE_ID;
        doc["qr_token"] = qrToken;
        String body;
        serializeJson(doc, body);
        apiClient.postJson("/iot/gates/scan-ticket", body);
    }

    // Monitor magnetic / track sensor transitions & safety close recovery
    bool arrived = false;
    bool passed = false;
    if (sensorMgr.pollTransition(arrived, passed)) {
        if (arrived) {
            const uint8_t* jpgBuf = nullptr;
            size_t jpgLen = 0;
            if (cameraMgr.captureJpegBuffer(&jpgBuf, jpgLen)) {
                apiClient.postMultipartImage("/iot/anpr/captures", jpgBuf, jpgLen, NUSAPARK_GATE_ID);
                cameraMgr.releaseBuffer();
            } else {
                JsonDocument doc;
                doc["gate_id"] = NUSAPARK_GATE_ID;
                doc["capture_status"] = "sensor_only";
                String body;
                serializeJson(doc, body);
                apiClient.postJson("/iot/gates/vehicle-detected", body);
            }
        } else if (passed) {
            gateAwaitingPassage = false;
            sendSensorEvent("vehicle_passed", false);
        }
    }

    if (gateAwaitingPassage && (nowMs - gateOpenedAt >= NUSAPARK_SENSOR_PASS_TIMEOUT_MS)) {
        gateAwaitingPassage = false;
        sendSensorEvent("sensor_timeout_recovery", sensorMgr.isVehiclePresent());
    }

    delay(50);
}

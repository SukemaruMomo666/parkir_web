#include "DeviceStatusManager.h"
#include <ArduinoJson.h>

DeviceStatusManager::DeviceStatusManager(
    const char* firmwareVersion,
    ApiClient& api,
    WiFiManager& wifi,
    ServoController& servo,
    MagneticSensorManager& sensor,
    CameraManager& camera,
    QRScannerManager& qr,
    LcdManager& lcd
)
    : firmwareVersion_(firmwareVersion),
      api_(api),
      wifi_(wifi),
      servo_(servo),
      sensor_(sensor),
      camera_(camera),
      qr_(qr),
      lcd_(lcd) {}

bool DeviceStatusManager::sendHeartbeat() {
    JsonDocument doc;
    doc["firmware_version"] = firmwareVersion_;
    doc["connection_status"] = wifi_.isConnected() ? "online" : "degraded";
    doc["uptime_seconds"] = (unsigned long)(millis() / 1000UL);
    doc["local_ip"] = wifi_.localIp();
    doc["rssi"] = wifi_.rssi();
    doc["free_heap"] = (unsigned long)ESP.getFreeHeap();
    doc["sensor_state"] = sensor_.statusString();
    doc["servo_angle"] = servo_.currentAngle();

    String body;
    serializeJson(doc, body);
    return api_.postJson("/iot/devices/heartbeat", body).networkOk();
}

bool DeviceStatusManager::sendTelemetry(const char* metricType, const char* metricValue) {
    JsonDocument doc;
    doc["metric_type"] = metricType;
    doc["metric_value"] = metricValue;
    doc["sensor_state"] = sensor_.statusString();
    doc["servo_angle"] = servo_.currentAngle();
    doc["rssi"] = wifi_.rssi();
    doc["free_heap"] = (unsigned long)ESP.getFreeHeap();

    JsonObject payload = doc["payload"].to<JsonObject>();
    payload["servo_status"] = servo_.statusString();
    payload["camera_status"] = camera_.isReady() ? "ready" : "unconfigured";
    payload["qr_scanner_status"] = qr_.statusString();
    payload["lcd_status"] = lcd_.statusString();

    String body;
    serializeJson(doc, body);
    return api_.postJson("/iot/devices/telemetry", body).networkOk();
}

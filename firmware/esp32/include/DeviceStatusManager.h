#pragma once
#include <Arduino.h>
#include "ApiClient.h"
#include "CameraManager.h"
#include "LcdManager.h"
#include "MagneticSensorManager.h"
#include "QRScannerManager.h"
#include "ServoController.h"
#include "WiFiManager.h"

class DeviceStatusManager {
public:
    DeviceStatusManager(
        const char* firmwareVersion,
        ApiClient& api,
        WiFiManager& wifi,
        ServoController& servo,
        MagneticSensorManager& sensor,
        CameraManager& camera,
        QRScannerManager& qr,
        LcdManager& lcd
    );

    bool sendHeartbeat();
    bool sendTelemetry(const char* metricType, const char* metricValue);

private:
    const char* firmwareVersion_;
    ApiClient& api_;
    WiFiManager& wifi_;
    ServoController& servo_;
    MagneticSensorManager& sensor_;
    CameraManager& camera_;
    QRScannerManager& qr_;
    LcdManager& lcd_;
};

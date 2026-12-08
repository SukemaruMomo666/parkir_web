#include "QRScannerManager.h"

QRScannerManager::QRScannerManager(int rxPin, int txPin)
    : rxPin_(rxPin), txPin_(txPin) {}

bool QRScannerManager::begin(unsigned long baudRate) {
    if (rxPin_ < 0 || txPin_ < 0) {
        ready_ = false;
        return false;
    }
    Serial2.begin(baudRate, SERIAL_8N1, rxPin_, txPin_);
    ready_ = true;
    return true;
}

bool QRScannerManager::readToken(String& outToken) {
    if (!ready_ || !Serial2.available()) {
        return false;
    }
    outToken = Serial2.readStringUntil('\n');
    outToken.trim();
    return outToken.length() > 0;
}

const char* QRScannerManager::statusString() const {
    return ready_ ? "ready" : "unconfigured";
}

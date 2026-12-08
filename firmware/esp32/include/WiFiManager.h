#pragma once
#include <Arduino.h>

class WiFiManager {
public:
    WiFiManager(const char* ssid, const char* password);
    bool begin(unsigned long timeoutMs = 15000);
    bool ensureConnected(unsigned long retryTimeoutMs = 5000);
    bool isConnected() const;
    int32_t rssi() const;
    String localIp() const;

private:
    const char* ssid_;
    const char* password_;
};

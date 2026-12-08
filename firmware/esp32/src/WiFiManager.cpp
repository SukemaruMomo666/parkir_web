#include "WiFiManager.h"
#include <WiFi.h>

WiFiManager::WiFiManager(const char* ssid, const char* password)
    : ssid_(ssid), password_(password) {}

bool WiFiManager::begin(unsigned long timeoutMs) {
    WiFi.mode(WIFI_STA);
    WiFi.setAutoReconnect(true);
    WiFi.begin(ssid_, password_);

    unsigned long start = millis();
    while (WiFi.status() != WL_CONNECTED && (millis() - start) < timeoutMs) {
        delay(250);
    }
    return isConnected();
}

bool WiFiManager::ensureConnected(unsigned long retryTimeoutMs) {
    if (isConnected()) return true;
    WiFi.disconnect();
    return begin(retryTimeoutMs);
}

bool WiFiManager::isConnected() const {
    return WiFi.status() == WL_CONNECTED;
}

int32_t WiFiManager::rssi() const {
    return isConnected() ? WiFi.RSSI() : -100;
}

String WiFiManager::localIp() const {
    return isConnected() ? WiFi.localIP().toString() : "0.0.0.0";
}

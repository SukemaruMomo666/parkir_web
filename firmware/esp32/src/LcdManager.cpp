#include "LcdManager.h"

/**
 * ST7789 SPI LCD Manager (User_Setup pin mappings in TFT_eSPI must match actual PCB wiring).
 */
bool LcdManager::begin() {
    // Initialize TFT_eSPI display once SPI pins are configured in device_config.h / TFT_eSPI User_Setup.h.
    initialized_ = false;
    return initialized_;
}

void LcdManager::showMessage(const String& title, const String& line1, const String& line2) {
    Serial.printf("[LCD] %s | %s | %s\n", title.c_str(), line1.c_str(), line2.c_str());
}

void LcdManager::showPaymentQr(const String& line1, const String& amountText, const String& qrPayload) {
    Serial.printf("[LCD QR] %s | %s | payload_len=%d\n", line1.c_str(), amountText.c_str(), qrPayload.length());
}

const char* LcdManager::statusString() const {
    return initialized_ ? "ready" : "unconfigured";
}

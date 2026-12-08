#pragma once
#include <Arduino.h>

class LcdManager {
public:
    bool begin();
    void showMessage(const String& title, const String& line1, const String& line2);
    void showPaymentQr(const String& line1, const String& amountText, const String& qrPayload);
    const char* statusString() const;

private:
    bool initialized_ = false;
};

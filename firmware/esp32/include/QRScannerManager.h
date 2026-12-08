#pragma once
#include <Arduino.h>

class QRScannerManager {
public:
    QRScannerManager(int rxPin, int txPin);
    bool begin(unsigned long baudRate = 9600);
    bool readToken(String& outToken);
    const char* statusString() const;

private:
    int rxPin_;
    int txPin_;
    bool ready_ = false;
};

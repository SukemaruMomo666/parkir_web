#pragma once
#include <Arduino.h>

class ServoController {
public:
    ServoController(int pwmPin, int closedAngle, int openAngle);
    bool begin();
    bool openBarrier();
    bool closeBarrier(bool vehiclePresent);
    bool isOpen() const;
    int currentAngle() const;
    const char* statusString() const;

private:
    int pwmPin_;
    int closedAngle_;
    int openAngle_;
    bool attached_ = false;
    bool isOpen_ = false;
    int currentAngle_;
};

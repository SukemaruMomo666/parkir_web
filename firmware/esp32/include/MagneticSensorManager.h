#pragma once
#include <Arduino.h>

class MagneticSensorManager {
public:
    explicit MagneticSensorManager(int sensorPin);
    bool begin();
    bool isVehiclePresent();
    bool pollTransition(bool& outArrived, bool& outPassed);
    const char* statusString() const;

private:
    int sensorPin_;
    bool ready_ = false;
    bool lastState_ = false;
};

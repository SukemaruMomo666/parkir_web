#include "MagneticSensorManager.h"

MagneticSensorManager::MagneticSensorManager(int sensorPin)
    : sensorPin_(sensorPin) {}

bool MagneticSensorManager::begin() {
    if (sensorPin_ < 0) {
        ready_ = false;
        return false;
    }
    pinMode(sensorPin_, INPUT);
    lastState_ = (digitalRead(sensorPin_) == HIGH);
    ready_ = true;
    return true;
}

bool MagneticSensorManager::isVehiclePresent() {
    if (!ready_) return false;
    return digitalRead(sensorPin_) == HIGH;
}

bool MagneticSensorManager::pollTransition(bool& outArrived, bool& outPassed) {
    outArrived = false;
    outPassed = false;
    if (!ready_) return false;

    bool current = isVehiclePresent();
    if (current != lastState_) {
        if (current) {
            outArrived = true;
        } else {
            outPassed = true;
        }
        lastState_ = current;
        return true;
    }
    return false;
}

const char* MagneticSensorManager::statusString() const {
    if (!ready_) return "unconfigured";
    return lastState_ ? "triggered" : "clear";
}

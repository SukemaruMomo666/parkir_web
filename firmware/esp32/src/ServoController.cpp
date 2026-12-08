#include "ServoController.h"
#include <ESP32Servo.h>

static Servo gateServoInstance;

ServoController::ServoController(int pwmPin, int closedAngle, int openAngle)
    : pwmPin_(pwmPin), closedAngle_(closedAngle), openAngle_(openAngle), currentAngle_(closedAngle) {}

bool ServoController::begin() {
    if (pwmPin_ < 0) {
        attached_ = false;
        return false;
    }
    gateServoInstance.attach(pwmPin_);
    gateServoInstance.write(closedAngle_);
    attached_ = true;
    isOpen_ = false;
    currentAngle_ = closedAngle_;
    return true;
}

bool ServoController::openBarrier() {
    if (!attached_) return false;
    gateServoInstance.write(openAngle_);
    isOpen_ = true;
    currentAngle_ = openAngle_;
    return true;
}

bool ServoController::closeBarrier(bool vehiclePresent) {
    // Safety interlock: NEVER close barrier arm while vehicle presence sensor is active
    if (!attached_ || vehiclePresent) {
        return false;
    }
    gateServoInstance.write(closedAngle_);
    isOpen_ = false;
    currentAngle_ = closedAngle_;
    return true;
}

bool ServoController::isOpen() const {
    return isOpen_;
}

int ServoController::currentAngle() const {
    return currentAngle_;
}

const char* ServoController::statusString() const {
    if (!attached_) return "unconfigured";
    return isOpen_ ? "open" : "closed";
}

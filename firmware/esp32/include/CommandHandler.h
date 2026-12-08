#pragma once
#include <Arduino.h>
#include "ApiClient.h"
#include "CommandGuard.h"
#include "LcdManager.h"
#include "MagneticSensorManager.h"
#include "ServoController.h"

class CommandHandler {
public:
    CommandHandler(
        int64_t gateId,
        ApiClient& api,
        ServoController& servo,
        LcdManager& lcd,
        MagneticSensorManager& sensor
    );

    void pollAndProcess();

private:
    int64_t gateId_;
    ApiClient& api_;
    ServoController& servo_;
    LcdManager& lcd_;
    MagneticSensorManager& sensor_;
    CommandGuard guard_;
};

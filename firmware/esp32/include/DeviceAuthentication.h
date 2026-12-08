#pragma once
#include <Arduino.h>

class DeviceAuthentication {
public:
    DeviceAuthentication(const char* deviceId, const char* deviceSecret);
    bool isConfigured() const;
    const char* deviceId() const;
    const char* deviceSecret() const;

private:
    const char* deviceId_;
    const char* deviceSecret_;
};

#include "DeviceAuthentication.h"
#include <cstring>

DeviceAuthentication::DeviceAuthentication(const char* deviceId, const char* deviceSecret)
    : deviceId_(deviceId), deviceSecret_(deviceSecret) {}

bool DeviceAuthentication::isConfigured() const {
    if (!deviceId_ || !deviceSecret_) return false;
    if (strlen(deviceId_) < 3 || strlen(deviceSecret_) < 8) return false;
    return strstr(deviceId_, "CHANGE_ME") == nullptr && strstr(deviceSecret_, "CHANGE_ME") == nullptr;
}

const char* DeviceAuthentication::deviceId() const {
    return deviceId_;
}

const char* DeviceAuthentication::deviceSecret() const {
    return deviceSecret_;
}

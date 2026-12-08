#pragma once
#include <Arduino.h>
#include "DeviceAuthentication.h"

struct ApiResponse {
    int httpCode;
    String body;
    bool networkOk() const { return httpCode >= 200 && httpCode < 300; }
};

class ApiClient {
public:
    ApiClient(const char* baseUrl, const DeviceAuthentication& auth, unsigned long timeoutMs = 5000);
    ApiResponse get(const String& path);
    ApiResponse postJson(const String& path, const String& jsonPayload);
    ApiResponse postMultipartImage(const String& path, const uint8_t* imageBytes, size_t imageLen, int64_t gateId);

private:
    String baseUrl_;
    const DeviceAuthentication& auth_;
    unsigned long timeoutMs_;
};

#include "ApiClient.h"
#include <HTTPClient.h>
#include <WiFiClientSecure.h>

#if __has_include("device_config.h")
#include "device_config.h"
#else
#include "device_config.example.h"
#endif

#ifndef NUSAPARK_ROOT_CA_PEM
#define NUSAPARK_ROOT_CA_PEM ""
#endif

static bool beginHttpTransport(HTTPClient& http, WiFiClientSecure& secureClient, const String& url) {
    if (url.startsWith("https://")) {
        const char* ca = NUSAPARK_ROOT_CA_PEM;
        if (ca == nullptr || strlen(ca) == 0) {
            // Refuse silent insecure TLS fallback when Root CA is unconfigured
            return false;
        }
        secureClient.setCACert(ca);
        return http.begin(secureClient, url);
    }

    return http.begin(url);
}

ApiClient::ApiClient(const char* baseUrl, const DeviceAuthentication& auth, unsigned long timeoutMs)
    : baseUrl_(baseUrl), auth_(auth), timeoutMs_(timeoutMs) {}

ApiResponse ApiClient::get(const String& path) {
    ApiResponse resp{-1, ""};
    if (!auth_.isConfigured()) {
        resp.httpCode = 401;
        return resp;
    }

    WiFiClientSecure secureClient;
    HTTPClient http;
    http.setTimeout(timeoutMs_);
    String url = baseUrl_ + path;

    if (!beginHttpTransport(http, secureClient, url)) {
        return resp;
    }

    http.addHeader("Accept", "application/json");
    http.addHeader("X-Device-Id", auth_.deviceId());
    http.addHeader("X-Device-Secret", auth_.deviceSecret());

    resp.httpCode = http.GET();
    if (resp.httpCode > 0) {
        resp.body = http.getString();
    }
    http.end();
    return resp;
}

ApiResponse ApiClient::postJson(const String& path, const String& jsonPayload) {
    ApiResponse resp{-1, ""};
    if (!auth_.isConfigured()) {
        resp.httpCode = 401;
        return resp;
    }

    WiFiClientSecure secureClient;
    HTTPClient http;
    http.setTimeout(timeoutMs_);
    String url = baseUrl_ + path;

    if (!beginHttpTransport(http, secureClient, url)) {
        return resp;
    }

    http.addHeader("Accept", "application/json");
    http.addHeader("Content-Type", "application/json");
    http.addHeader("X-Device-Id", auth_.deviceId());
    http.addHeader("X-Device-Secret", auth_.deviceSecret());

    resp.httpCode = http.POST(jsonPayload);
    if (resp.httpCode > 0) {
        resp.body = http.getString();
    }
    http.end();
    return resp;
}

ApiResponse ApiClient::postMultipartImage(const String& path, const uint8_t* imageBytes, size_t imageLen, int64_t gateId) {
    ApiResponse resp{-1, ""};
    if (!auth_.isConfigured() || imageBytes == nullptr || imageLen == 0) {
        resp.httpCode = 400;
        return resp;
    }

    const String boundary = "----NusaParkESP32Boundary";
    String head = "--" + boundary + "\r\n";
    head += "Content-Disposition: form-data; name=\"gate_id\"\r\n\r\n" + String((long)gateId) + "\r\n";
    head += "--" + boundary + "\r\n";
    head += "Content-Disposition: form-data; name=\"image\"; filename=\"capture.jpg\"\r\n";
    head += "Content-Type: image/jpeg\r\n\r\n";
    String tail = "\r\n--" + boundary + "--\r\n";

    size_t totalLen = head.length() + imageLen + tail.length();
    uint8_t* payload = (uint8_t*)malloc(totalLen);
    if (payload == nullptr) {
        return resp;
    }

    memcpy(payload, head.c_str(), head.length());
    memcpy(payload + head.length(), imageBytes, imageLen);
    memcpy(payload + head.length() + imageLen, tail.c_str(), tail.length());

    WiFiClientSecure secureClient;
    HTTPClient http;
    http.setTimeout(timeoutMs_);
    String url = baseUrl_ + path;
    if (!beginHttpTransport(http, secureClient, url)) {
        free(payload);
        return resp;
    }

    http.addHeader("Accept", "application/json");
    http.addHeader("Content-Type", "multipart/form-data; boundary=" + boundary);
    http.addHeader("X-Device-Id", auth_.deviceId());
    http.addHeader("X-Device-Secret", auth_.deviceSecret());

    resp.httpCode = http.POST(payload, totalLen);
    if (resp.httpCode > 0) {
        resp.body = http.getString();
    }
    http.end();
    free(payload);
    return resp;
}

#include "CameraManager.h"

/**
 * ESP32-S3 OV5640 Camera Manager.
 * Note: Concrete camera_config_t pin mapping MUST be supplied after verifying board schematic.
 */
bool CameraManager::begin() {
    // Hardware camera initialization must be bound once OV5640 PCB pins are verified.
    ready_ = false;
    return ready_;
}

bool CameraManager::isReady() const {
    return ready_;
}

bool CameraManager::captureSnapshot(String& outCaptureRef) {
    if (!ready_) {
        return false;
    }
    outCaptureRef = "/captures/pending-hardware-binding.jpg";
    return true;
}

bool CameraManager::captureJpegBuffer(const uint8_t** outBuf, size_t& outLen) {
    *outBuf = nullptr;
    outLen = 0;
    if (!ready_) {
        return false;
    }
    // Bind esp_camera_fb_get() when OV5640 PCB pins are verified against hardware schematic.
    return false;
}

void CameraManager::releaseBuffer() {
    // Bind esp_camera_fb_return(fb) when OV5640 hardware driver is enabled.
}

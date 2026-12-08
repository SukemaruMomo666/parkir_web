#pragma once
#include <Arduino.h>

class CameraManager {
public:
    bool begin();
    bool isReady() const;
    bool captureSnapshot(String& outCaptureRef);
    bool captureJpegBuffer(const uint8_t** outBuf, size_t& outLen);
    void releaseBuffer();

private:
    bool ready_ = false;
};

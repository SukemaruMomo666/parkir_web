#pragma once
#include <cstdint>
#include <string>
#include <vector>

/**
 * Pure C++ gate command safety & idempotency guard (shared by ESP32 firmware & native unit tests).
 */
struct GateCommandEnvelope {
    int64_t id = 0;
    std::string commandUuid;
    int64_t gateId = 0;
    std::string commandType;
    int64_t expiresEpochSec = 0;
};

class CommandGuard {
public:
    explicit CommandGuard(int64_t expectedGateId, size_t maxHistory = 32)
        : expectedGateId_(expectedGateId), maxHistory_(maxHistory) {}

    bool validateExecution(
        const GateCommandEnvelope& cmd,
        int64_t currentEpochSec,
        bool vehiclePresent,
        std::string& outError
    ) {
        if (cmd.id <= 0 || cmd.commandUuid.empty()) {
            outError = "MISSING_COMMAND_ID";
            return false;
        }
        if (cmd.gateId != expectedGateId_) {
            outError = "GATE_ID_MISMATCH";
            return false;
        }
        if (cmd.expiresEpochSec > 0 && currentEpochSec > cmd.expiresEpochSec) {
            outError = "COMMAND_EXPIRED";
            return false;
        }
        for (const auto& seen : executedUuids_) {
            if (seen == cmd.commandUuid) {
                outError = "DUPLICATE_COMMAND";
                return false;
            }
        }
        if (cmd.commandType == "CLOSE_GATE" && vehiclePresent) {
            outError = "VEHICLE_PRESENT_SAFETY_INTERLOCK";
            return false;
        }
        return true;
    }

    void markExecuted(const std::string& commandUuid) {
        if (commandUuid.empty()) return;
        if (executedUuids_.size() >= maxHistory_) {
            executedUuids_.erase(executedUuids_.begin());
        }
        executedUuids_.push_back(commandUuid);
    }

private:
    int64_t expectedGateId_;
    size_t maxHistory_;
    std::vector<std::string> executedUuids_;
};

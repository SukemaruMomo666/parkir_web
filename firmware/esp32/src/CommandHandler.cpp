#include "CommandHandler.h"
#include <ArduinoJson.h>

CommandHandler::CommandHandler(
    int64_t gateId,
    ApiClient& api,
    ServoController& servo,
    LcdManager& lcd,
    MagneticSensorManager& sensor
)
    : gateId_(gateId), api_(api), servo_(servo), lcd_(lcd), sensor_(sensor), guard_(gateId) {}

static void reportAck(ApiClient& api, int64_t cmdId, const char* status, const char* msg) {
    JsonDocument doc;
    doc["status"] = status;
    doc["message"] = msg;
    String body;
    serializeJson(doc, body);
    api.postJson("/iot/devices/commands/" + String((long)cmdId) + "/acknowledge", body);
}

static void reportResult(ApiClient& api, int64_t cmdId, const char* status, const char* err, const char* servoStatus) {
    JsonDocument doc;
    doc["status"] = status;
    if (err && strlen(err) > 0) doc["error_message"] = err;
    JsonObject payload = doc["result_payload"].to<JsonObject>();
    payload["servo_status"] = servoStatus;
    String body;
    serializeJson(doc, body);
    api.postJson("/iot/devices/commands/" + String((long)cmdId) + "/result", body);
}

void CommandHandler::pollAndProcess() {
    ApiResponse resp = api_.get("/iot/devices/commands");
    if (!resp.networkOk()) {
        return;
    }

    JsonDocument doc;
    DeserializationError err = deserializeJson(doc, resp.body);
    if (err) {
        return;
    }

    JsonArray commands = doc["data"].as<JsonArray>();
    if (commands.isNull()) {
        return;
    }

    int64_t serverEpoch = doc["meta"]["server_epoch"] | (int64_t)0;

    for (JsonObject cmdObj : commands) {
        GateCommandEnvelope env;
        env.id = cmdObj["id"] | 0;
        env.commandUuid = std::string((const char*)(cmdObj["command_uuid"] | ""));
        env.gateId = cmdObj["gate_id"] | 0;
        env.commandType = std::string((const char*)(cmdObj["command_type"] | ""));
        env.expiresEpochSec = cmdObj["expires_at_epoch"] | (int64_t)0;

        std::string guardError;
        bool vehiclePresent = sensor_.isVehiclePresent();
        if (!guard_.validateExecution(env, serverEpoch, vehiclePresent, guardError)) {
            reportAck(api_, env.id, "failed", guardError.c_str());
            continue;
        }

        reportAck(api_, env.id, "acknowledged", "Command accepted by controller");

        bool execOk = false;
        const char* execErr = "";
        JsonObject payload = cmdObj["payload"].as<JsonObject>();

        if (env.commandType == "OPEN_GATE") {
            execOk = servo_.openBarrier();
            if (!execOk) execErr = "SERVO_UNCONFIGURED_OR_FAULT";
        } else if (env.commandType == "CLOSE_GATE") {
            execOk = servo_.closeBarrier(sensor_.isVehiclePresent());
            if (!execOk) execErr = sensor_.isVehiclePresent() ? "VEHICLE_PRESENT_SAFETY_INTERLOCK" : "SERVO_UNCONFIGURED_OR_FAULT";
        } else if (env.commandType == "DISPLAY_MESSAGE") {
            String title = String((const char*)(payload["title"] | "NusaPark"));
            String line1 = String((const char*)(payload["line_1"] | "NusaPark"));
            String line2 = String((const char*)(payload["line_2"] | ""));
            lcd_.showMessage(title, line1, line2);
            execOk = true;
        } else if (env.commandType == "DISPLAY_PAYMENT_QR") {
            String line1 = String((const char*)(payload["line_1"] | "SCAN QRIS"));
            String line2 = String((const char*)(payload["line_2"] | ""));
            String qr = String((const char*)(payload["qr_payload"] | ""));
            lcd_.showPaymentQr(line1, line2, qr);
            execOk = true;
        } else if (env.commandType == "GET_DEVICE_STATUS") {
            execOk = true;
        } else if (env.commandType == "RESET_DEVICE") {
            execOk = true;
        } else {
            execErr = "UNKNOWN_COMMAND_TYPE";
        }

        if (execOk) {
            guard_.markExecuted(env.commandUuid);
            reportResult(api_, env.id, "executed", "", servo_.statusString());
        } else {
            reportResult(api_, env.id, "failed", execErr, servo_.statusString());
        }
    }
}

#include <unity.h>
#include "CommandGuard.h"

void test_valid_command_is_accepted_and_duplicate_rejected() {
    CommandGuard guard(10);
    GateCommandEnvelope cmd{1, "uuid-open-1", 10, "OPEN_GATE", 2000};
    std::string err;

    TEST_ASSERT_TRUE(guard.validateExecution(cmd, 1500, false, err));
    guard.markExecuted(cmd.commandUuid);

    TEST_ASSERT_FALSE(guard.validateExecution(cmd, 1505, false, err));
    TEST_ASSERT_EQUAL_STRING("DUPLICATE_COMMAND", err.c_str());
}

void test_wrong_gate_id_is_rejected() {
    CommandGuard guard(10);
    GateCommandEnvelope cmd{2, "uuid-wrong-gate", 99, "OPEN_GATE", 2000};
    std::string err;

    TEST_ASSERT_FALSE(guard.validateExecution(cmd, 1500, false, err));
    TEST_ASSERT_EQUAL_STRING("GATE_ID_MISMATCH", err.c_str());
}

void test_expired_command_is_rejected() {
    CommandGuard guard(10);
    GateCommandEnvelope cmd{3, "uuid-expired", 10, "OPEN_GATE", 1400};
    std::string err;

    TEST_ASSERT_FALSE(guard.validateExecution(cmd, 1500, false, err));
    TEST_ASSERT_EQUAL_STRING("COMMAND_EXPIRED", err.c_str());
}

void test_close_gate_blocked_when_vehicle_present() {
    CommandGuard guard(10);
    GateCommandEnvelope cmd{4, "uuid-close-unsafe", 10, "CLOSE_GATE", 2000};
    std::string err;

    TEST_ASSERT_FALSE(guard.validateExecution(cmd, 1500, true, err));
    TEST_ASSERT_EQUAL_STRING("VEHICLE_PRESENT_SAFETY_INTERLOCK", err.c_str());

    TEST_ASSERT_TRUE(guard.validateExecution(cmd, 1500, false, err));
}

int main(int argc, char** argv) {
    UNITY_BEGIN();
    RUN_TEST(test_valid_command_is_accepted_and_duplicate_rejected);
    RUN_TEST(test_wrong_gate_id_is_rejected);
    RUN_TEST(test_expired_command_is_rejected);
    RUN_TEST(test_close_gate_blocked_when_vehicle_present);
    return UNITY_END();
}

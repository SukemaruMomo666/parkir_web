<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gate_commands', function (Blueprint $table) {
            if (! Schema::hasColumn('gate_commands', 'parking_session_id')) {
                $table->foreignId('parking_session_id')
                    ->nullable()
                    ->after('iot_device_id')
                    ->constrained('parking_sessions')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('gate_commands', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->unique()->after('issued_by_user_id');
            }
            if (! Schema::hasColumn('gate_commands', 'delivered_at')) {
                $table->timestamp('delivered_at')->nullable()->after('issued_at');
            }
            if (! Schema::hasColumn('gate_commands', 'executed_at')) {
                $table->timestamp('executed_at')->nullable()->after('acknowledged_at');
            }
            if (! Schema::hasColumn('gate_commands', 'result_payload_json')) {
                $table->json('result_payload_json')->nullable()->after('ack_payload_json');
            }
            if (! Schema::hasColumn('gate_commands', 'error_message')) {
                $table->string('error_message', 255)->nullable()->after('result_payload_json');
            }

            $table->index(['iot_device_id', 'status', 'expires_at'], 'gate_commands_iot_status_expires_idx');
        });

        Schema::table('parking_gates', function (Blueprint $table) {
            if (! Schema::hasColumn('parking_gates', 'vehicle_present')) {
                $table->boolean('vehicle_present')->default(false)->after('connection_status');
            }
            if (! Schema::hasColumn('parking_gates', 'last_sensor_event_at')) {
                $table->timestamp('last_sensor_event_at')->nullable()->after('vehicle_present');
            }
            if (! Schema::hasColumn('parking_gates', 'last_command_id')) {
                $table->unsignedBigInteger('last_command_id')->nullable()->after('last_sensor_event_at');
            }
            if (! Schema::hasColumn('parking_gates', 'servo_status')) {
                $table->string('servo_status', 32)->nullable()->after('last_command_id');
            }
            if (! Schema::hasColumn('parking_gates', 'sensor_status')) {
                $table->string('sensor_status', 32)->nullable()->after('servo_status');
            }
            if (! Schema::hasColumn('parking_gates', 'camera_status')) {
                $table->string('camera_status', 32)->nullable()->after('sensor_status');
            }
            if (! Schema::hasColumn('parking_gates', 'qr_scanner_status')) {
                $table->string('qr_scanner_status', 32)->nullable()->after('camera_status');
            }
            if (! Schema::hasColumn('parking_gates', 'lcd_status')) {
                $table->string('lcd_status', 32)->nullable()->after('qr_scanner_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('parking_gates', function (Blueprint $table) {
            foreach ([
                'lcd_status',
                'qr_scanner_status',
                'camera_status',
                'sensor_status',
                'servo_status',
                'last_command_id',
                'last_sensor_event_at',
                'vehicle_present',
            ] as $col) {
                if (Schema::hasColumn('parking_gates', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('gate_commands', function (Blueprint $table) {
            $table->dropIndex('gate_commands_iot_status_expires_idx');

            if (Schema::hasColumn('gate_commands', 'idempotency_key')) {
                $table->dropUnique(['idempotency_key']);
                $table->dropColumn('idempotency_key');
            }
            if (Schema::hasColumn('gate_commands', 'parking_session_id')) {
                $table->dropConstrainedForeignId('parking_session_id');
            }
            foreach (['error_message', 'result_payload_json', 'executed_at', 'delivered_at'] as $col) {
                if (Schema::hasColumn('gate_commands', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

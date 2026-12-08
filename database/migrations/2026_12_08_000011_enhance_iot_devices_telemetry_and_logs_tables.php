<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('iot_devices', function (Blueprint $table) {
            if (! Schema::hasColumn('iot_devices', 'description')) {
                $table->text('description')->nullable()->after('device_name');
            }
            if (! Schema::hasColumn('iot_devices', 'uptime_seconds')) {
                $table->unsignedBigInteger('uptime_seconds')->nullable()->after('firmware_version');
            }
            if (! Schema::hasColumn('iot_devices', 'last_heartbeat_at')) {
                $table->timestamp('last_heartbeat_at')->nullable()->after('last_seen_at');
            }
            if (! Schema::hasColumn('iot_devices', 'heartbeat_interval_seconds')) {
                $table->unsignedSmallInteger('heartbeat_interval_seconds')->default(30)->after('last_heartbeat_at');
            }
            if (! Schema::hasColumn('iot_devices', 'config_json')) {
                $table->json('config_json')->nullable()->after('metadata_json');
            }
            if (! Schema::hasColumn('iot_devices', 'config_version')) {
                $table->unsignedInteger('config_version')->default(1)->after('config_json');
            }
            if (! Schema::hasColumn('iot_devices', 'last_error_message')) {
                $table->string('last_error_message', 255)->nullable()->after('config_version');
            }
        });

        Schema::table('device_telemetry', function (Blueprint $table) {
            if (! Schema::hasColumn('device_telemetry', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->unique()->after('gate_id');
            }
            if (! Schema::hasColumn('device_telemetry', 'metric_type')) {
                $table->string('metric_type', 50)->nullable()->after('idempotency_key');
            }
            if (! Schema::hasColumn('device_telemetry', 'metric_value')) {
                $table->string('metric_value', 120)->nullable()->after('metric_type');
            }
            if (! Schema::hasColumn('device_telemetry', 'device_measured_at')) {
                $table->timestamp('device_measured_at')->nullable()->after('recorded_at');
            }
        });

        Schema::table('device_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('device_logs', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->unique()->after('gate_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('device_logs', function (Blueprint $table) {
            if (Schema::hasColumn('device_logs', 'idempotency_key')) {
                $table->dropUnique(['idempotency_key']);
                $table->dropColumn('idempotency_key');
            }
        });

        Schema::table('device_telemetry', function (Blueprint $table) {
            if (Schema::hasColumn('device_telemetry', 'idempotency_key')) {
                $table->dropUnique(['idempotency_key']);
                $table->dropColumn('idempotency_key');
            }
            foreach (['device_measured_at', 'metric_value', 'metric_type'] as $col) {
                if (Schema::hasColumn('device_telemetry', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('iot_devices', function (Blueprint $table) {
            foreach ([
                'last_error_message',
                'config_version',
                'config_json',
                'heartbeat_interval_seconds',
                'last_heartbeat_at',
                'uptime_seconds',
                'description',
            ] as $col) {
                if (Schema::hasColumn('iot_devices', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

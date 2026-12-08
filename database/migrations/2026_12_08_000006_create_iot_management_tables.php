<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->string('category', 50);
            $table->json('capabilities_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('iot_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('gate_id')->nullable()->constrained('parking_gates')->nullOnDelete();
            $table->foreignId('device_type_id')->nullable()->constrained('device_types')->nullOnDelete();
            $table->foreignId('parent_device_id')->nullable()->constrained('iot_devices')->nullOnDelete();
            $table->string('device_code', 64)->unique();
            $table->string('device_name', 120);
            $table->string('device_type', 50);
            $table->string('serial_number', 100)->unique();
            $table->string('connection_status', 32)->default('offline');
            $table->string('operational_status', 32)->default('active');
            $table->timestamp('last_seen_at')->nullable();
            $table->string('firmware_version', 32)->nullable();
            $table->string('local_ip', 45)->nullable();
            $table->string('mac_address', 20)->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['vendor_id', 'location_id', 'connection_status'], 'iot_devices_conn_idx');
            $table->index(['vendor_id', 'operational_status'], 'iot_devices_ops_idx');
            $table->index('gate_id');
        });

        Schema::create('device_credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('iot_device_id')->constrained('iot_devices')->cascadeOnDelete();
            $table->string('auth_type', 32)->default('hmac_secret');
            $table->string('identifier', 100)->unique();
            $table->string('secret_hash', 255);
            $table->string('secret_prefix', 16)->nullable();
            $table->json('scopes_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('rotated_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'iot_device_id', 'is_active'], 'device_creds_active_idx');
        });

        Schema::create('device_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('iot_device_id')->constrained('iot_devices')->cascadeOnDelete();
            $table->foreignId('gate_id')->nullable()->constrained('parking_gates')->nullOnDelete();
            $table->string('log_level', 20)->default('info');
            $table->string('event_type', 50);
            $table->text('message');
            $table->json('context_json')->nullable();
            $table->timestamp('logged_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['iot_device_id', 'logged_at']);
            $table->index(['vendor_id', 'log_level', 'logged_at']);
        });

        Schema::create('device_telemetry', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('iot_device_id')->constrained('iot_devices')->cascadeOnDelete();
            $table->foreignId('gate_id')->nullable()->constrained('parking_gates')->nullOnDelete();
            $table->decimal('cpu_temp', 5, 2)->nullable();
            $table->unsignedInteger('free_heap')->nullable();
            $table->smallInteger('rssi')->nullable();
            $table->decimal('voltage', 5, 2)->nullable();
            $table->string('sensor_state', 32)->nullable();
            $table->unsignedSmallInteger('servo_angle')->nullable();
            $table->json('payload_json')->nullable();
            $table->timestamp('recorded_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['iot_device_id', 'recorded_at']);
            $table->index(['vendor_id', 'recorded_at']);
        });

        Schema::create('gate_commands', function (Blueprint $table) {
            $table->id();
            $table->string('command_uuid', 36)->unique();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('gate_id')->constrained('parking_gates')->cascadeOnDelete();
            $table->foreignId('iot_device_id')->nullable()->constrained('iot_devices')->nullOnDelete();
            $table->foreignId('issued_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('command_type', 32);
            $table->string('source', 32)->default('vendor_web');
            $table->string('reason', 255)->nullable();
            $table->json('payload_json')->nullable();
            $table->string('status', 32)->default('queued');
            $table->json('ack_payload_json')->nullable();
            $table->timestamp('issued_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'gate_id', 'status']);
        });

        Schema::create('gate_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('gate_id')->constrained('parking_gates')->cascadeOnDelete();
            $table->foreignId('iot_device_id')->nullable()->constrained('iot_devices')->nullOnDelete();
            $table->foreignId('parking_session_id')->nullable()->constrained('parking_sessions')->nullOnDelete();
            $table->string('event_type', 50);
            $table->string('plate_number', 20)->nullable();
            $table->decimal('confidence_score', 5, 2)->nullable();
            $table->string('image_path', 255)->nullable();
            $table->json('payload_json')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['vendor_id', 'gate_id', 'occurred_at']);
            $table->index(['plate_number', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gate_events');
        Schema::dropIfExists('gate_commands');
        Schema::dropIfExists('device_telemetry');
        Schema::dropIfExists('device_logs');
        Schema::dropIfExists('device_credentials');
        Schema::dropIfExists('iot_devices');
        Schema::dropIfExists('device_types');
    }
};

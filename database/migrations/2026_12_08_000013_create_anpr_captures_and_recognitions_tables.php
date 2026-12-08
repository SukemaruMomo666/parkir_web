<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('anpr_captures', function (Blueprint $table) {
            $table->id();
            $table->string('capture_uuid', 36)->unique();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('gate_id')->nullable()->constrained('parking_gates')->nullOnDelete();
            $table->foreignId('iot_device_id')->constrained('iot_devices')->cascadeOnDelete();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->string('image_disk', 32)->default('local');
            $table->string('image_path', 255);
            $table->string('image_mime', 64);
            $table->unsignedInteger('image_size_bytes');
            $table->string('image_sha256', 64);
            $table->timestamp('captured_at')->nullable();
            $table->timestamp('received_at');
            $table->string('processing_status', 32)->default('pending');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('deleted_file_at')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'location_id', 'received_at'], 'anpr_cap_v_loc_rec_idx');
            $table->index(['iot_device_id', 'image_sha256', 'received_at'], 'anpr_cap_dev_hash_idx');
        });

        Schema::create('anpr_recognitions', function (Blueprint $table) {
            $table->id();
            $table->string('recognition_uuid', 36)->unique();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('gate_id')->nullable()->constrained('parking_gates')->nullOnDelete();
            $table->foreignId('iot_device_id')->constrained('iot_devices')->cascadeOnDelete();
            $table->foreignId('anpr_capture_id')->constrained('anpr_captures')->cascadeOnDelete();
            $table->foreignId('gate_event_id')->nullable()->constrained('gate_events')->nullOnDelete();
            $table->foreignId('parking_session_id')->nullable()->constrained('parking_sessions')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->string('raw_plate', 32)->nullable();
            $table->string('normalized_plate', 24)->nullable();
            $table->string('plate_key', 24)->nullable();
            $table->boolean('pattern_valid')->default(false);
            $table->decimal('confidence_score', 5, 2)->nullable();
            $table->string('confidence_tier', 16)->nullable();
            $table->string('processing_status', 32)->default('pending');
            $table->unsignedInteger('processing_time_ms')->nullable();
            $table->string('provider_name', 64);
            $table->boolean('is_simulated')->default(true);
            $table->string('review_status', 32)->default('pending_review');
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_notes', 255)->nullable();
            $table->string('error_message', 255)->nullable();
            $table->json('raw_result_json')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'location_id', 'created_at'], 'anpr_rec_v_loc_idx');
            $table->index(['plate_key', 'created_at'], 'anpr_rec_plate_key_idx');
            $table->index(['processing_status', 'review_status'], 'anpr_rec_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('anpr_recognitions');
        Schema::dropIfExists('anpr_captures');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->string('reservation_code', 40)->unique();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('parking_area_id')->nullable()->constrained('parking_areas')->nullOnDelete();
            $table->foreignId('parking_slot_id')->nullable()->constrained('parking_slots')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('parking_rate_id')->nullable()->constrained('parking_rates')->nullOnDelete();
            $table->string('plate_number', 20);
            $table->string('vehicle_type', 32)->default('car');
            $table->timestamp('scheduled_start_at');
            $table->timestamp('scheduled_end_at');
            $table->unsignedBigInteger('parking_fee')->default(0);
            $table->unsignedBigInteger('reservation_fee')->default(0);
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->json('rate_snapshot_json')->nullable();
            $table->string('qr_checkin_code', 64)->nullable()->unique();
            $table->string('status', 32)->default('pending_payment');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['user_id', 'status']);
            $table->index(['vendor_id', 'location_id', 'scheduled_start_at'], 'reservations_vendor_schedule_idx');
        });

        Schema::create('parking_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('session_code', 40)->unique();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('parking_area_id')->nullable()->constrained('parking_areas')->nullOnDelete();
            $table->foreignId('parking_slot_id')->nullable()->constrained('parking_slots')->nullOnDelete();
            $table->foreignId('entry_gate_id')->nullable()->constrained('parking_gates')->nullOnDelete();
            $table->foreignId('exit_gate_id')->nullable()->constrained('parking_gates')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('parking_rate_id')->nullable()->constrained('parking_rates')->nullOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained('reservations')->nullOnDelete();
            $table->string('plate_number', 20);
            $table->string('vehicle_type', 32)->default('car');
            $table->string('entry_method', 32)->default('anpr');
            $table->string('entry_image_path', 255)->nullable();
            $table->string('exit_image_path', 255)->nullable();
            $table->timestamp('entered_at');
            $table->timestamp('exited_at')->nullable();
            $table->unsignedInteger('duration_minutes')->nullable();
            $table->json('rate_snapshot_json');
            $table->unsignedBigInteger('calculated_fee')->default(0);
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('total_fee')->default(0);
            $table->string('status', 32)->default('active');
            $table->string('payment_status', 32)->default('unpaid');
            $table->string('flag_reason', 255)->nullable();
            $table->text('resolved_notes')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'location_id', 'status']);
            $table->index(['user_id', 'status']);
            $table->index(['plate_number', 'status']);
        });

        Schema::create('parking_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('parking_session_id')->constrained('parking_sessions')->cascadeOnDelete();
            $table->string('ticket_code', 40)->unique();
            $table->text('qr_payload');
            $table->string('barcode_value', 64)->nullable();
            $table->string('status', 32)->default('issued');
            $table->timestamp('issued_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('scanned_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'parking_session_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parking_tickets');
        Schema::dropIfExists('parking_sessions');
        Schema::dropIfExists('reservations');
    }
};

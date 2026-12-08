<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->string('code', 32)->unique();
            $table->string('name', 150);
            $table->string('slug', 160)->unique();
            $table->text('address');
            $table->string('city', 80);
            $table->string('province', 80)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->json('operating_hours_json')->nullable();
            $table->boolean('is_24_hours')->default(false);
            $table->boolean('supports_reservation')->default(true);
            $table->boolean('supports_anpr')->default(true);
            $table->boolean('supports_ev_charging')->default(false);
            $table->unsignedInteger('total_capacity')->default(0);
            $table->string('status', 32)->default('operational');
            $table->string('image_path', 255)->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['vendor_id', 'status']);
            $table->index(['city', 'status']);
            $table->index(['latitude', 'longitude']);
        });

        Schema::create('parking_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 100);
            $table->string('floor_label', 32)->nullable();
            $table->string('zone_type', 32)->default('regular');
            $table->unsignedInteger('capacity')->default(0);
            $table->string('status', 32)->default('active');
            $table->json('map_layout_json')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['location_id', 'code']);
            $table->index(['vendor_id', 'location_id']);
        });

        Schema::create('parking_gates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('parking_area_id')->nullable()->constrained('parking_areas')->nullOnDelete();
            $table->string('code', 32);
            $table->string('name', 100);
            $table->string('direction', 32)->default('entry');
            $table->string('barrier_state', 32)->default('closed');
            $table->string('operational_status', 32)->default('online');
            $table->timestamp('last_command_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['location_id', 'code']);
            $table->index(['vendor_id', 'location_id', 'operational_status']);
        });

        Schema::create('parking_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('parking_area_id')->constrained('parking_areas')->cascadeOnDelete();
            $table->string('slot_code', 32);
            $table->string('vehicle_type', 32)->default('car');
            $table->string('occupancy_status', 32)->default('available');
            $table->boolean('is_reservable')->default(true);
            $table->integer('coord_x')->nullable();
            $table->integer('coord_y')->nullable();
            $table->timestamp('last_status_changed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['parking_area_id', 'slot_code']);
            $table->index(['vendor_id', 'location_id', 'occupancy_status']);
        });

        Schema::create('parking_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
            $table->foreignId('parking_area_id')->nullable()->constrained('parking_areas')->nullOnDelete();
            $table->string('name', 100);
            $table->string('vehicle_type', 32)->default('car');
            $table->string('pricing_model', 32)->default('progressive');
            $table->unsignedSmallInteger('base_duration_minutes')->default(60);
            $table->unsignedBigInteger('base_fee')->default(0);
            $table->unsignedBigInteger('hourly_fee')->default(0);
            $table->unsignedBigInteger('daily_max_fee')->nullable();
            $table->unsignedSmallInteger('grace_period_minutes')->default(10);
            $table->unsignedBigInteger('reservation_fee')->default(0);
            $table->json('rules_json')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('effective_from')->nullable();
            $table->timestamp('effective_until')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['vendor_id', 'location_id', 'vehicle_type', 'is_active'], 'parking_rates_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parking_rates');
        Schema::dropIfExists('parking_slots');
        Schema::dropIfExists('parking_gates');
        Schema::dropIfExists('parking_areas');
        Schema::dropIfExists('locations');
    }
};

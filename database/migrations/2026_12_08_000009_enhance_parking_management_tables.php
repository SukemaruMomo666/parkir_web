<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            if (! Schema::hasColumn('locations', 'description')) {
                $table->text('description')->nullable()->after('slug');
            }
            if (! Schema::hasColumn('locations', 'postal_code')) {
                $table->string('postal_code', 20)->nullable()->after('province');
            }
            if (! Schema::hasColumn('locations', 'timezone')) {
                $table->string('timezone', 64)->default('Asia/Jakarta')->after('longitude');
            }
            if (! Schema::hasColumn('locations', 'opening_time')) {
                $table->string('opening_time', 8)->nullable()->after('timezone');
            }
            if (! Schema::hasColumn('locations', 'closing_time')) {
                $table->string('closing_time', 8)->nullable()->after('opening_time');
            }
            if (! Schema::hasColumn('locations', 'operational_days')) {
                $table->json('operational_days')->nullable()->after('closing_time');
            }
            if (! Schema::hasColumn('locations', 'contact_phone')) {
                $table->string('contact_phone', 32)->nullable()->after('operational_days');
            }
            if (! Schema::hasColumn('locations', 'contact_person')) {
                $table->string('contact_person', 120)->nullable()->after('contact_phone');
            }
            if (! Schema::hasColumn('locations', 'facility_type')) {
                $table->string('facility_type', 64)->default('Commercial Mall')->after('contact_person');
            }
            if (! Schema::hasColumn('locations', 'zone')) {
                $table->string('zone', 120)->nullable()->after('facility_type');
            }
            if (! Schema::hasColumn('locations', 'status_note')) {
                $table->text('status_note')->nullable()->after('status');
            }
        });

        Schema::table('parking_areas', function (Blueprint $table) {
            if (! Schema::hasColumn('parking_areas', 'description')) {
                $table->text('description')->nullable()->after('name');
            }
            if (! Schema::hasColumn('parking_areas', 'vehicle_category')) {
                $table->string('vehicle_category', 32)->default('car')->after('description');
            }
            if (! Schema::hasColumn('parking_areas', 'gates_assigned')) {
                $table->string('gates_assigned', 255)->nullable()->after('zone_type');
            }

            $table->index(['location_id', 'vehicle_category'], 'parking_areas_loc_category_idx');
        });

        Schema::table('parking_slots', function (Blueprint $table) {
            if (! Schema::hasColumn('parking_slots', 'slot_number')) {
                $table->string('slot_number', 32)->nullable()->after('slot_code');
            }
            if (! Schema::hasColumn('parking_slots', 'iot_device_id')) {
                $table->foreignId('iot_device_id')
                    ->nullable()
                    ->after('parking_area_id')
                    ->constrained('iot_devices')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('parking_slots', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('is_reservable');
            }
            if (! Schema::hasColumn('parking_slots', 'maintenance_note')) {
                $table->text('maintenance_note')->nullable()->after('is_active');
            }

            $table->index(['parking_area_id', 'occupancy_status', 'is_active'], 'parking_slots_area_occ_active_idx');
        });

        Schema::table('parking_gates', function (Blueprint $table) {
            if (! Schema::hasColumn('parking_gates', 'description')) {
                $table->text('description')->nullable()->after('direction');
            }
            if (! Schema::hasColumn('parking_gates', 'connection_status')) {
                $table->string('connection_status', 32)->default('offline')->after('operational_status');
            }
            if (! Schema::hasColumn('parking_gates', 'associated_device_id')) {
                $table->foreignId('associated_device_id')
                    ->nullable()
                    ->after('parking_area_id')
                    ->constrained('iot_devices')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('parking_gates', 'last_activity_at')) {
                $table->timestamp('last_activity_at')->nullable()->after('last_command_at');
            }
            if (! Schema::hasColumn('parking_gates', 'lane_name')) {
                $table->string('lane_name', 100)->nullable()->after('name');
            }
            if (! Schema::hasColumn('parking_gates', 'barrier_type')) {
                $table->string('barrier_type', 64)->nullable()->after('lane_name');
            }

            $table->index(['location_id', 'connection_status'], 'parking_gates_loc_conn_idx');
        });

        Schema::table('parking_rates', function (Blueprint $table) {
            if (! Schema::hasColumn('parking_rates', 'description')) {
                $table->text('description')->nullable()->after('name');
            }
            if (! Schema::hasColumn('parking_rates', 'applicable_days')) {
                $table->json('applicable_days')->nullable()->after('reservation_fee');
            }
        });

        if (! Schema::hasTable('parking_rate_histories')) {
            Schema::create('parking_rate_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('parking_rate_id')->constrained('parking_rates')->cascadeOnDelete();
                $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
                $table->foreignId('location_id')->constrained('locations')->cascadeOnDelete();
                $table->foreignId('changed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 32);
                $table->json('snapshot_json');
                $table->string('change_reason', 255)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['parking_rate_id', 'created_at'], 'parking_rate_histories_rate_idx');
                $table->index(['vendor_id', 'location_id'], 'parking_rate_histories_tenant_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('parking_rate_histories');

        Schema::table('parking_rates', function (Blueprint $table) {
            foreach (['applicable_days', 'description'] as $col) {
                if (Schema::hasColumn('parking_rates', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('parking_gates', function (Blueprint $table) {
            $table->dropIndex('parking_gates_loc_conn_idx');
            if (Schema::hasColumn('parking_gates', 'associated_device_id')) {
                $table->dropConstrainedForeignId('associated_device_id');
            }
            foreach (['barrier_type', 'lane_name', 'last_activity_at', 'connection_status', 'description'] as $col) {
                if (Schema::hasColumn('parking_gates', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('parking_slots', function (Blueprint $table) {
            $table->dropIndex('parking_slots_area_occ_active_idx');
            if (Schema::hasColumn('parking_slots', 'iot_device_id')) {
                $table->dropConstrainedForeignId('iot_device_id');
            }
            foreach (['maintenance_note', 'is_active', 'slot_number'] as $col) {
                if (Schema::hasColumn('parking_slots', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('parking_areas', function (Blueprint $table) {
            $table->dropIndex('parking_areas_loc_category_idx');
            foreach (['gates_assigned', 'vehicle_category', 'description'] as $col) {
                if (Schema::hasColumn('parking_areas', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('locations', function (Blueprint $table) {
            foreach ([
                'status_note',
                'zone',
                'facility_type',
                'contact_person',
                'contact_phone',
                'operational_days',
                'closing_time',
                'opening_time',
                'timezone',
                'postal_code',
                'description',
            ] as $col) {
                if (Schema::hasColumn('locations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_uuid', 64)->unique();
            $table->string('event_type', 64);
            $table->string('source', 64);
            $table->string('category', 32)->default('system');
            $table->string('priority', 20)->default('info');
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('iot_device_id')->nullable()->constrained('iot_devices')->nullOnDelete();
            $table->string('related_type', 120)->nullable();
            $table->string('related_id', 64)->nullable();
            $table->string('dedupe_key', 120)->nullable();
            $table->json('payload_json');
            $table->string('processing_status', 24)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['event_type', 'occurred_at'], 'system_events_type_idx');
            $table->index(['vendor_id', 'occurred_at'], 'system_events_vendor_idx');
            $table->index(['processing_status', 'created_at'], 'system_events_status_idx');
            $table->index(['dedupe_key', 'occurred_at'], 'system_events_dedupe_idx');
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('category', 32);
            $table->boolean('in_app_enabled')->default(true);
            $table->boolean('email_enabled')->default(false);
            $table->boolean('push_enabled')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'category'], 'notif_prefs_user_category_uq');
        });

        Schema::table('notifications', function (Blueprint $table) {
            if (! Schema::hasColumn('notifications', 'system_event_id')) {
                $table->foreignId('system_event_id')->nullable()->after('vendor_id')
                    ->constrained('system_events')->nullOnDelete();
            }
            if (! Schema::hasColumn('notifications', 'location_id')) {
                $table->foreignId('location_id')->nullable()->after('vendor_id')
                    ->constrained('locations')->nullOnDelete();
            }
            if (! Schema::hasColumn('notifications', 'priority')) {
                $table->string('priority', 20)->default('info')->after('category');
            }
            if (! Schema::hasColumn('notifications', 'dedupe_key')) {
                $table->string('dedupe_key', 120)->nullable()->after('reference_id');
            }
            if (! Schema::hasColumn('notifications', 'delivery_channel')) {
                $table->string('delivery_channel', 32)->default('in_app')->after('is_read');
            }
            if (! Schema::hasColumn('notifications', 'delivery_status')) {
                $table->string('delivery_status', 32)->default('delivered')->after('delivery_channel');
            }
            if (! Schema::hasColumn('notifications', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('read_at');
            }

            $table->index(['user_id', 'dedupe_key', 'created_at'], 'notifications_dedupe_idx');
            $table->index(['portal_scope', 'priority', 'is_read'], 'notifications_priority_idx');
        });
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            $table->dropIndex('notifications_dedupe_idx');
            $table->dropIndex('notifications_priority_idx');

            foreach (['system_event_id', 'location_id'] as $fkCol) {
                if (Schema::hasColumn('notifications', $fkCol)) {
                    $table->dropConstrainedForeignId($fkCol);
                }
            }

            foreach (['priority', 'dedupe_key', 'delivery_channel', 'delivery_status', 'archived_at'] as $col) {
                if (Schema::hasColumn('notifications', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('system_events');
    }
};

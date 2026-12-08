<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            if (! Schema::hasColumn('locations', 'reservation_policy_json')) {
                $table->json('reservation_policy_json')->nullable()->after('supports_ev_charging');
            }
        });

        Schema::table('reservations', function (Blueprint $table) {
            if (! Schema::hasColumn('reservations', 'reservation_type')) {
                $table->string('reservation_type', 24)->default('area_capacity')->after('reservation_code');
            }
            if (! Schema::hasColumn('reservations', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->unique()->after('reservation_type');
            }
            if (! Schema::hasColumn('reservations', 'payment_status')) {
                $table->string('payment_status', 32)->default('unpaid')->after('status');
            }
            if (! Schema::hasColumn('reservations', 'payment_expires_at')) {
                $table->timestamp('payment_expires_at')->nullable()->after('payment_status');
            }
            if (! Schema::hasColumn('reservations', 'paid_at')) {
                $table->timestamp('paid_at')->nullable()->after('payment_expires_at');
            }
            if (! Schema::hasColumn('reservations', 'qr_token')) {
                $table->string('qr_token', 128)->nullable()->unique()->after('qr_checkin_code');
            }
            if (! Schema::hasColumn('reservations', 'qr_payload')) {
                $table->text('qr_payload')->nullable()->after('qr_token');
            }
            if (! Schema::hasColumn('reservations', 'qr_expires_at')) {
                $table->timestamp('qr_expires_at')->nullable()->after('qr_payload');
            }
            if (! Schema::hasColumn('reservations', 'qr_used_at')) {
                $table->timestamp('qr_used_at')->nullable()->after('qr_expires_at');
            }
            if (! Schema::hasColumn('reservations', 'qr_cancelled_at')) {
                $table->timestamp('qr_cancelled_at')->nullable()->after('qr_used_at');
            }
            if (! Schema::hasColumn('reservations', 'checked_in_at')) {
                $table->timestamp('checked_in_at')->nullable()->after('qr_cancelled_at');
            }
            if (! Schema::hasColumn('reservations', 'checked_in_by_user_id')) {
                $table->foreignId('checked_in_by_user_id')->nullable()->after('checked_in_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('reservations', 'checked_in_method')) {
                $table->string('checked_in_method', 32)->nullable()->after('checked_in_by_user_id');
            }
            if (! Schema::hasColumn('reservations', 'completed_at')) {
                $table->timestamp('completed_at')->nullable()->after('checked_in_method');
            }
            if (! Schema::hasColumn('reservations', 'expired_at')) {
                $table->timestamp('expired_at')->nullable()->after('completed_at');
            }
            if (! Schema::hasColumn('reservations', 'no_show_at')) {
                $table->timestamp('no_show_at')->nullable()->after('expired_at');
            }
            if (! Schema::hasColumn('reservations', 'cancelled_by_user_id')) {
                $table->foreignId('cancelled_by_user_id')->nullable()->after('cancelled_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('reservations', 'cancellation_reason')) {
                $table->string('cancellation_reason', 255)->nullable()->after('cancelled_by_user_id');
            }
            if (! Schema::hasColumn('reservations', 'refund_status')) {
                $table->string('refund_status', 32)->nullable()->after('cancellation_reason');
            }
            if (! Schema::hasColumn('reservations', 'refund_amount')) {
                $table->unsignedBigInteger('refund_amount')->default(0)->after('refund_status');
            }
            if (! Schema::hasColumn('reservations', 'metadata_json')) {
                $table->json('metadata_json')->nullable()->after('refund_amount');
            }

            $table->index(['parking_slot_id', 'status', 'scheduled_start_at', 'scheduled_end_at'], 'reservations_slot_window_idx');
            $table->index(['parking_area_id', 'status', 'scheduled_start_at', 'scheduled_end_at'], 'reservations_area_window_idx');
            $table->index(['location_id', 'status', 'payment_expires_at'], 'reservations_expiry_idx');
        });

        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'reservation_id')) {
                $table->foreignId('reservation_id')->nullable()->after('parking_session_id')
                    ->constrained('reservations')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'reservation_id')) {
                $table->dropConstrainedForeignId('reservation_id');
            }
        });

        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex('reservations_slot_window_idx');
            $table->dropIndex('reservations_area_window_idx');
            $table->dropIndex('reservations_expiry_idx');

            foreach (['checked_in_by_user_id', 'cancelled_by_user_id'] as $fkCol) {
                if (Schema::hasColumn('reservations', $fkCol)) {
                    $table->dropConstrainedForeignId($fkCol);
                }
            }

            foreach (['idempotency_key', 'qr_token'] as $uqCol) {
                if (Schema::hasColumn('reservations', $uqCol)) {
                    $table->dropUnique([$uqCol]);
                    $table->dropColumn($uqCol);
                }
            }

            foreach ([
                'reservation_type',
                'payment_status',
                'payment_expires_at',
                'paid_at',
                'qr_payload',
                'qr_expires_at',
                'qr_used_at',
                'qr_cancelled_at',
                'checked_in_at',
                'checked_in_method',
                'completed_at',
                'expired_at',
                'no_show_at',
                'cancellation_reason',
                'refund_status',
                'refund_amount',
                'metadata_json',
            ] as $col) {
                if (Schema::hasColumn('reservations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('locations', function (Blueprint $table) {
            if (Schema::hasColumn('locations', 'reservation_policy_json')) {
                $table->dropColumn('reservation_policy_json');
            }
        });
    }
};

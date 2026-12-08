<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parking_sessions', function (Blueprint $table) {
            if (! Schema::hasColumn('parking_sessions', 'idempotency_key')) {
                $table->string('idempotency_key', 100)->nullable()->unique()->after('session_code');
            }
            if (! Schema::hasColumn('parking_sessions', 'exit_idempotency_key')) {
                $table->string('exit_idempotency_key', 100)->nullable()->unique()->after('idempotency_key');
            }
            if (! Schema::hasColumn('parking_sessions', 'anpr_raw_plate')) {
                $table->string('anpr_raw_plate', 20)->nullable()->after('plate_number');
            }
            if (! Schema::hasColumn('parking_sessions', 'anpr_confidence')) {
                $table->decimal('anpr_confidence', 5, 2)->nullable()->after('anpr_raw_plate');
            }
            if (! Schema::hasColumn('parking_sessions', 'plate_corrected_at')) {
                $table->timestamp('plate_corrected_at')->nullable()->after('anpr_confidence');
            }
            if (! Schema::hasColumn('parking_sessions', 'plate_corrected_by')) {
                $table->foreignId('plate_corrected_by')->nullable()->after('plate_corrected_at')
                    ->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('parking_sessions', 'exit_authorized_at')) {
                $table->timestamp('exit_authorized_at')->nullable()->after('exited_at');
            }
            if (! Schema::hasColumn('parking_sessions', 'paid_at')) {
                $table->timestamp('paid_at')->nullable()->after('payment_status');
            }
        });

        Schema::table('parking_tickets', function (Blueprint $table) {
            if (! Schema::hasColumn('parking_tickets', 'qr_token')) {
                $table->string('qr_token', 128)->nullable()->unique()->after('ticket_code');
            }
            if (! Schema::hasColumn('parking_tickets', 'used_at')) {
                $table->timestamp('used_at')->nullable()->after('scanned_at');
            }
            if (! Schema::hasColumn('parking_tickets', 'cancelled_at')) {
                $table->timestamp('cancelled_at')->nullable()->after('used_at');
            }
        });

        Schema::table('payments', function (Blueprint $table) {
            if (! Schema::hasColumn('payments', 'parking_session_id')) {
                $table->foreignId('parking_session_id')->nullable()->after('transaction_id')
                    ->constrained('parking_sessions')->nullOnDelete();
            }
            if (! Schema::hasColumn('payments', 'failure_reason')) {
                $table->string('failure_reason', 255)->nullable()->after('status');
            }
            if (! Schema::hasColumn('payments', 'refunded_amount')) {
                $table->unsignedBigInteger('refunded_amount')->default(0)->after('amount');
            }
        });

        if (! Schema::hasTable('payment_webhook_logs')) {
            Schema::create('payment_webhook_logs', function (Blueprint $table) {
                $table->id();
                $table->string('provider', 40);
                $table->string('event_id', 120);
                $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
                $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
                $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
                $table->boolean('signature_valid')->default(false);
                $table->unsignedSmallInteger('http_status')->default(200);
                $table->string('processing_status', 30)->default('received');
                $table->string('rejection_reason', 255)->nullable();
                $table->json('payload_json');
                $table->json('headers_json')->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->unique(['provider', 'event_id'], 'payment_webhook_logs_provider_event_uq');
                $table->index(['vendor_id', 'created_at'], 'payment_webhook_logs_vendor_idx');
                $table->index(['processing_status', 'created_at'], 'payment_webhook_logs_status_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_logs');

        Schema::table('payments', function (Blueprint $table) {
            if (Schema::hasColumn('payments', 'parking_session_id')) {
                $table->dropConstrainedForeignId('parking_session_id');
            }
            foreach (['refunded_amount', 'failure_reason'] as $col) {
                if (Schema::hasColumn('payments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('parking_tickets', function (Blueprint $table) {
            if (Schema::hasColumn('parking_tickets', 'qr_token')) {
                $table->dropUnique(['qr_token']);
                $table->dropColumn('qr_token');
            }
            foreach (['cancelled_at', 'used_at'] as $col) {
                if (Schema::hasColumn('parking_tickets', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('parking_sessions', function (Blueprint $table) {
            if (Schema::hasColumn('parking_sessions', 'plate_corrected_by')) {
                $table->dropConstrainedForeignId('plate_corrected_by');
            }
            foreach (['idempotency_key', 'exit_idempotency_key'] as $uniqueCol) {
                if (Schema::hasColumn('parking_sessions', $uniqueCol)) {
                    $table->dropUnique([$uniqueCol]);
                    $table->dropColumn($uniqueCol);
                }
            }
            foreach (['paid_at', 'exit_authorized_at', 'plate_corrected_at', 'anpr_confidence', 'anpr_raw_plate'] as $col) {
                if (Schema::hasColumn('parking_sessions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};

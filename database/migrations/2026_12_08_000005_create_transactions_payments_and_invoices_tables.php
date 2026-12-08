<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name', 100);
            $table->string('provider', 50)->nullable();
            $table->string('processing_type', 32)->default('qr_code');
            $table->boolean('is_active')->default(true);
            $table->json('config_json')->nullable();
            $table->timestamps();

            $table->unique(['vendor_id', 'code']);
            $table->index('is_active');
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_reference', 64)->unique();
            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('parking_session_id')->nullable()->constrained('parking_sessions')->nullOnDelete();
            $table->foreignId('reservation_id')->nullable()->constrained('reservations')->nullOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            $table->string('transaction_type', 32)->default('parking_session');
            $table->unsignedBigInteger('gross_amount');
            $table->unsignedBigInteger('platform_fee_amount')->default(0);
            $table->unsignedBigInteger('vendor_net_amount')->default(0);
            $table->string('currency', 3)->default('IDR');
            $table->string('status', 32)->default('pending');
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('reconciled_at')->nullable();
            $table->foreignId('reconciled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reconciliation_notes')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'status', 'created_at']);
            $table->index(['user_id', 'created_at']);
            $table->index('parking_session_id');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_reference', 64)->unique();
            $table->string('idempotency_key', 100)->unique();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained('payment_methods')->nullOnDelete();
            $table->string('gateway_provider', 50);
            $table->string('external_payment_id', 120)->nullable()->index();
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3)->default('IDR');
            $table->string('status', 32)->default('initiated');
            $table->text('qr_payload')->nullable();
            $table->text('checkout_url')->nullable();
            $table->boolean('verified_by_webhook')->default(false);
            $table->timestamp('webhook_verified_at')->nullable();
            $table->json('webhook_payload_json')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'status']);
            $table->index(['transaction_id', 'status']);
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 64)->unique();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->nullOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->string('invoice_type', 32)->default('parking_receipt');
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('status', 32)->default('issued');
            $table->timestamp('due_date')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('line_items_json')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'status']);
        });

        Schema::create('vendor_billing', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->string('billing_cycle', 32)->default('monthly');
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedBigInteger('subscription_amount')->default(0);
            $table->unsignedBigInteger('platform_commission_amount')->default(0);
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->unsignedBigInteger('total_due')->default(0);
            $table->unsignedBigInteger('paid_amount')->default(0);
            $table->string('status', 32)->default('unpaid');
            $table->timestamp('due_date')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['vendor_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_billing');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('payment_methods');
    }
};

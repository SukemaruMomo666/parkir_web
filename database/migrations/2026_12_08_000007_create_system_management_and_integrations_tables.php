<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->cascadeOnDelete();
            $table->string('portal_scope', 32)->default('driver');
            $table->string('category', 50);
            $table->string('title', 150);
            $table->text('message');
            $table->string('reference_type', 64)->nullable();
            $table->string('reference_id', 64)->nullable();
            $table->string('action_url', 255)->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamp('read_at')->nullable();
            $table->json('metadata_json')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'is_read', 'created_at']);
            $table->index(['vendor_id', 'portal_scope', 'is_read']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_role', 64)->nullable();
            $table->string('action', 100);
            $table->string('auditable_type', 120)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('request_id', 64)->nullable();
            $table->timestamp('created_at');

            $table->index(['vendor_id', 'created_at']);
            $table->index(['actor_user_id', 'created_at']);
            $table->index(['auditable_type', 'auditable_id']);
        });

        Schema::create('external_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->string('integration_code', 64)->unique();
            $table->string('name', 120);
            $table->string('provider_type', 50);
            $table->string('adapter_type', 32)->default('rest_api');
            $table->string('endpoint_url', 255)->nullable();
            $table->string('credential_hash', 255)->nullable();
            $table->json('config_json')->nullable();
            $table->string('status', 32)->default('active');
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['vendor_id', 'status']);
        });

        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('external_integration_id')->constrained('external_integrations')->cascadeOnDelete();
            $table->string('direction', 20)->default('outbound');
            $table->string('event_type', 64);
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->string('status', 32)->default('success');
            $table->text('error_message')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('logged_at');
            $table->timestamp('created_at')->nullable();

            $table->index(['vendor_id', 'external_integration_id', 'logged_at'], 'integration_logs_vendor_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('external_integrations');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications');
    }
};

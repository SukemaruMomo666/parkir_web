<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendors', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name', 150);
            $table->string('legal_name', 150)->nullable();
            $table->string('slug', 160)->unique();
            $table->string('tax_id', 32)->nullable();
            $table->string('contact_email', 150)->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->text('address')->nullable();
            $table->string('city', 80)->nullable();
            $table->string('province', 80)->nullable();
            $table->string('status', 32)->default('active');
            $table->unsignedSmallInteger('platform_fee_bps')->default(500);
            $table->json('settings_json')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('city');
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 64)->unique();
            $table->string('name', 100);
            $table->string('scope', 32)->default('vendor');
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->timestamps();

            $table->index('scope');
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('module', 50);
            $table->string('name', 120);
            $table->string('description', 255)->nullable();
            $table->timestamps();

            $table->index('module');
        });

        Schema::create('role_permission', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();

            $table->primary(['role_id', 'permission_id']);
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'role_id', 'vendor_id']);
            $table->index(['user_id', 'vendor_id']);
        });

        Schema::create('vendor_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
            $table->string('role_slug', 64)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->string('status', 32)->default('active');
            $table->json('assigned_location_ids')->nullable();
            $table->timestamp('invited_at')->nullable();
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();

            $table->unique(['vendor_id', 'user_id']);
            $table->index(['vendor_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        // Non-destructive evolution of existing users table (keeps legacy vendor_id string column intact)
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'primary_vendor_id')) {
                $table->foreignId('primary_vendor_id')
                    ->nullable()
                    ->after('vendor_id')
                    ->constrained('vendors')
                    ->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'national_id_number')) {
                $table->string('national_id_number', 64)->nullable()->after('phone');
            }
            if (! Schema::hasColumn('users', 'notification_preferences')) {
                $table->json('notification_preferences')->nullable()->after('status');
            }
            if (! Schema::hasColumn('users', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        // Non-destructive evolution of existing vehicles table
        Schema::table('vehicles', function (Blueprint $table) {
            if (! Schema::hasColumn('vehicles', 'plate_normalized')) {
                $table->string('plate_normalized', 20)->nullable()->after('plate_number');
                $table->index('plate_normalized');
            }
            if (! Schema::hasColumn('vehicles', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            if (Schema::hasColumn('vehicles', 'plate_normalized')) {
                $table->dropIndex(['plate_normalized']);
                $table->dropColumn('plate_normalized');
            }
            if (Schema::hasColumn('vehicles', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'primary_vendor_id')) {
                $table->dropConstrainedForeignId('primary_vendor_id');
            }
            foreach (['national_id_number', 'notification_preferences'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
            if (Schema::hasColumn('users', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::dropIfExists('vendor_user');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('role_permission');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('vendors');
    }
};

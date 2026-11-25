<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('username', 100)->unique();
            $table->string('full_name', 160);
            $table->string('email')->nullable()->unique();
            $table->string('password');
            $table->string('status', 20)->default('active')->index();
            $table->text('mfa_secret')->nullable();
            $table->timestamp('mfa_confirmed_at')->nullable();
            $table->unsignedBigInteger('last_totp_step')->nullable();
            $table->text('recovery_codes')->nullable();
            $table->unsignedInteger('mfa_failed_attempts')->default(0);
            $table->timestamp('mfa_locked_until')->nullable();
            $table->unsignedInteger('auth_version')->default(1);
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('password_changed_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('staff_sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignUuid('user_id')->nullable()->constrained('staff_users')->cascadeOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        Schema::create('staff_auth_throttles', function (Blueprint $table): void {
            $table->string('key', 64)->primary();
            $table->unsignedInteger('failures')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_auth_throttles');
        Schema::dropIfExists('staff_sessions');
        Schema::dropIfExists('staff_users');
    }
};

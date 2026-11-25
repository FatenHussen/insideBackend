<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('identity_users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('phone', 20)->unique();
            $table->string('display_name', 120);
            $table->string('email')->nullable();
            $table->string('profile_image_path')->nullable();
            $table->string('preferred_language', 5)->default('ar');
            $table->string('status', 30)->default('active')->index();
            $table->json('requested_account_types');
            $table->boolean('marketing_opt_in')->default(false);
            $table->timestamp('phone_verified_at');
            $table->timestamps();
        });
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });
        Schema::create('user_devices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('identity_users')->restrictOnDelete();
            $table->uuid('device_identifier');
            $table->foreignUuid('token_id')->nullable()->constrained('personal_access_tokens')->nullOnDelete();
            $table->string('name', 120)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'device_identifier']);
        });
        Schema::create('otp_phone_states', function (Blueprint $table): void {
            $table->string('phone_hash', 64)->primary();
            $table->unsignedInteger('failed_attempts')->default(0);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->timestamps();
        });
        Schema::create('authentication_rate_locks', function (Blueprint $table): void {
            $table->string('key', 64)->primary();
        });
        Schema::create('otp_challenges', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('phone_hash', 64)->index();
            $table->text('phone');
            $table->string('code_hash', 64);
            $table->string('device_hash', 64);
            $table->string('purpose', 30);
            $table->foreignUuid('user_id')->nullable()->constrained('identity_users')->restrictOnDelete();
            $table->string('delivery_status', 20)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('invalidated_at')->nullable();
            $table->timestamps();
        });
        Schema::create('otp_request_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('phone_hash', 64);
            $table->string('device_hash', 64);
            $table->string('ip_hash', 64);
            $table->timestamp('created_at');
            $table->index(['phone_hash', 'created_at']);
            $table->index(['device_hash', 'created_at']);
            $table->index(['ip_hash', 'created_at']);
        });
        Schema::create('consent_records', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('identity_users')->restrictOnDelete();
            $table->string('document_type', 40);
            $table->string('document_version', 80);
            $table->timestamp('accepted_at');
        });
        Schema::create('account_deletion_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('identity_users')->restrictOnDelete();
            $table->string('status', 40)->default('awaiting_integrations');
            $table->json('pending_integrations');
            $table->timestamp('confirmed_at');
            $table->timestamps();
        });
        Schema::create('identity_outbox_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('event_type');
            $table->uuid('aggregate_id')->index();
            $table->json('payload');
            $table->timestamp('occurred_at');
            $table->timestamp('dispatched_at')->nullable();
        });
    }

    public function down(): void
    {
        foreach (['identity_outbox_events', 'account_deletion_requests', 'consent_records', 'otp_request_events', 'otp_challenges', 'authentication_rate_locks', 'otp_phone_states', 'user_devices', 'personal_access_tokens', 'identity_users'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};

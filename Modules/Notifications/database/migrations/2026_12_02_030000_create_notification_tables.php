<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M14 Notifications, D1 (FR-NTF-01–06, FR-ADM-09).
 *
 * The inbox stores the rendered wording so a later template change never
 * rewrites history. Deduplication is per recipient: a retried job carrying the
 * same business key cannot create a second notification. Push delivery is a
 * separate record per notification and channel, so a retried delivery is
 * claimed once. SMS is deliberately absent: it is reserved for OTP (FR-NTF-06).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications_inbox', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('recipient_type', 20);
            $table->uuid('recipient_id');
            $table->string('type', 80);
            $table->string('category', 20)->default('operational');
            $table->string('title_ar', 200);
            $table->string('title_en', 200);
            $table->string('body_ar', 1000);
            $table->string('body_en', 1000);
            $table->json('data');
            $table->char('dedupe_hash', 64)->nullable()->unique('notifications_inbox_dedupe_uq');
            $table->uuid('campaign_id')->nullable()->index();
            $table->dateTime('read_at')->nullable();
            $table->dateTime('created_at');
            $table->index(['recipient_type', 'recipient_id', 'created_at'], 'notifications_inbox_recipient_idx');
            $table->index(['recipient_type', 'recipient_id', 'read_at'], 'notifications_inbox_unread_idx');
        });

        Schema::create('notification_device_tokens', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('identity_users')->cascadeOnDelete();
            $table->string('platform', 20);
            $table->char('token_hash', 64)->unique('notification_device_tokens_hash_uq');
            $table->text('token');
            $table->dateTime('last_registered_at');
            $table->dateTime('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'revoked_at'], 'notification_device_tokens_user_idx');
        });

        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('notification_id')->constrained('notifications_inbox')->cascadeOnDelete();
            $table->string('channel', 20);
            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('provider_reference', 200)->nullable();
            $table->string('last_error', 300)->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['notification_id', 'channel'], 'notification_deliveries_channel_uq');
            $table->index(['status', 'created_at'], 'notification_deliveries_status_idx');
        });

        Schema::create('notification_campaigns', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('category', 20);
            $table->string('title_ar', 200);
            $table->string('title_en', 200);
            $table->string('body_ar', 1000);
            $table->string('body_en', 1000);
            $table->json('audience');
            $table->json('deep_link')->nullable();
            $table->string('status', 20)->default('draft');
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('dispatch_started_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->foreignUuid('created_by')->constrained('staff_users')->restrictOnDelete();
            $table->foreignUuid('sent_by')->nullable()->constrained('staff_users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['status', 'scheduled_at'], 'notification_campaigns_due_idx');
        });

        Schema::create('notification_campaign_recipients', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('campaign_id')->constrained('notification_campaigns')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('identity_users')->cascadeOnDelete();
            $table->uuid('notification_id')->nullable();
            $table->dateTime('delivered_at');
            $table->unique(['campaign_id', 'user_id'], 'notification_campaign_recipients_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_campaign_recipients');
        Schema::dropIfExists('notification_campaigns');
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('notification_device_tokens');
        Schema::dropIfExists('notifications_inbox');
    }
};

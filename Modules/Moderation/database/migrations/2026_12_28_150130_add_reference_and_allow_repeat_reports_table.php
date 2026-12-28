<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The same user may report the same listing and reason again after the
 * previous report is closed. MySQL has no partial unique index, so the old
 * unique triple is replaced by a lookup index and the open-report check
 * lives in the application.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->dropUnique('moderation_listing_reports_uq');
            $table->index(['listing_id', 'reporter_user_id', 'reason', 'status'], 'moderation_listing_reports_open_idx');
        });
    }

    public function down(): void
    {
        Schema::table('moderation_listing_reports', function (Blueprint $table): void {
            $table->dropIndex('moderation_listing_reports_open_idx');
            $table->unique(['listing_id', 'reporter_user_id', 'reason'], 'moderation_listing_reports_uq');
        });
    }
};

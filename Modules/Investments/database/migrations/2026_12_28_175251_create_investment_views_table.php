<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The «860 مشاهدة» figures on the developer and company screens: one row per
 * viewer per public project or opportunity detail per day. A viewer is a
 * hashed customer id, or a hashed IP address and user agent for anonymous
 * callers, so no personal data is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investment_views', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            /** project | opportunity */
            $table->string('subject_type', 20);
            $table->uuid('subject_id');
            $table->char('viewer_key', 64);
            $table->date('viewed_on');
            $table->dateTime('created_at');
            $table->unique(['subject_type', 'subject_id', 'viewer_key', 'viewed_on'], 'investment_views_daily_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investment_views');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «منشور · 240 مشاهدة» (Figma 1:10171) and the office total (1:13317): a
 * listing counts each viewer once a day. The day rows hold only a keyed
 * hash of the viewer and are pruned after two days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listings', function (Blueprint $table): void {
            $table->unsignedInteger('views_count')->default(0)->after('revision_counter');
        });

        Schema::create('listing_view_days', function (Blueprint $table): void {
            $table->foreignUuid('listing_id')->constrained('listings')->cascadeOnDelete();
            $table->char('viewer_hash', 64);
            $table->date('viewed_on');
            $table->timestamp('created_at')->nullable();
            $table->primary(['listing_id', 'viewer_hash', 'viewed_on'], 'listing_view_days_pk');
            $table->index('viewed_on', 'listing_view_days_viewed_on_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listing_view_days');
        Schema::table('listings', function (Blueprint $table): void {
            $table->dropColumn('views_count');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «اختر العقارات الظاهرة» (Figma 1:15335): the listings the office
 * keeps visible when a downgrade applies, and the renewal it applied to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_scheduled_changes', function (Blueprint $table): void {
            $table->json('keep_listing_ids')->nullable()->after('requested_by');
            $table->foreignUuid('applied_subscription_id')->nullable()->after('applied_at')->constrained('subscriptions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_scheduled_changes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('applied_subscription_id');
            $table->dropColumn('keep_listing_ids');
        });
    }
};

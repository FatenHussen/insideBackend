<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «ميّز الإعلان بعد القبول» (Figma 1:14072): an office asks at submit for
 * the listing to be featured from its package credit once it is approved.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_revisions', function (Blueprint $table): void {
            $table->boolean('feature_on_approval')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('listing_revisions', function (Blueprint $table): void {
            $table->dropColumn('feature_on_approval');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-LST-09 AC-2: a featuring credit returns when the featuring is cancelled
 * before it starts. The usage row is kept and marked reversed rather than
 * deleted, so the consumption history stays complete.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_feature_usages', function (Blueprint $table): void {
            $table->dateTime('reversed_at')->nullable();
            $table->string('reversal_reason', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('subscription_feature_usages', function (Blueprint $table): void {
            $table->dropColumn(['reversed_at', 'reversal_reason']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-LST-01 AC-4: the wizard step (1–4) a publisher last reached in a draft,
 * so "My listings" can resume it ("draft · step 3 of 4"). It is progress
 * metadata kept beside the payload, never part of the reviewed content.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_revisions', function (Blueprint $table): void {
            $table->unsignedTinyInteger('wizard_step')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listing_revisions', function (Blueprint $table): void {
            $table->dropColumn('wizard_step');
        });
    }
};

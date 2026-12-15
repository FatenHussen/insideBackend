<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * UC-14 / FR-REQ-05 AC-3: the "not suitable" answer carries an optional
 * structured reason (price, location, size, condition, other) beside the
 * existing free-text reason, so the team can act on it without reading text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_request_offers', function (Blueprint $table): void {
            $table->string('response_reason_code', 30)->nullable()->after('response');
        });
    }

    public function down(): void
    {
        Schema::table('property_request_offers', function (Blueprint $table): void {
            $table->dropColumn('response_reason_code');
        });
    }
};

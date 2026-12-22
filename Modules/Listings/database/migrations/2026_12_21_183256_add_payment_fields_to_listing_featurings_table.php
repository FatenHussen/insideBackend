<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-LST-09 D2: a featuring may be paid instead of drawn from office package
 * credit, including for an owner's listing, which has no office or
 * subscription. The payment id (a plain reference, unique) makes a retried
 * fulfilment find the featuring it already created.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_featurings', function (Blueprint $table): void {
            $table->uuid('organization_id')->nullable()->change();
            $table->uuid('subscription_id')->nullable()->change();
            $table->uuid('payment_id')->nullable()->unique('listing_featurings_payment_uq')->after('feature_usage_id');
        });
    }

    public function down(): void
    {
        Schema::table('listing_featurings', function (Blueprint $table): void {
            $table->dropUnique('listing_featurings_payment_uq');
            $table->dropColumn('payment_id');
        });
    }
};

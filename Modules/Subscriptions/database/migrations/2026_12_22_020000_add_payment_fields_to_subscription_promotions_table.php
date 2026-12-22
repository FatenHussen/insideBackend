<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-OFC-09 / UC-28 (D3): an office buys a promoted placement itself. Such a
 * promotion has no staff creator; it carries the customer who paid and the
 * payment id (a plain reference, unique), so a retried fulfilment finds the
 * promotion it already created.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_promotions', function (Blueprint $table): void {
            $table->uuid('created_by')->nullable()->change();
            $table->uuid('payment_id')->nullable()->unique('subscription_promotions_payment_uq')->after('source');
            $table->uuid('purchased_by_user_id')->nullable()->after('payment_id');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_promotions', function (Blueprint $table): void {
            $table->dropUnique('subscription_promotions_payment_uq');
            $table->dropColumn(['payment_id', 'purchased_by_user_id']);
        });
    }
};

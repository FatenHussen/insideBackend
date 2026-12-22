<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * D2 (UC-26): which subscription a confirmed payment created, renewed or
 * upgraded. The payment id is the key, so a retried fulfilment finds the
 * first outcome instead of applying the purchase twice. The payment id is a
 * plain reference: Subscriptions does not depend on the Payments module.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_payment_applications', function (Blueprint $table): void {
            $table->uuid('payment_id')->primary();
            $table->foreignUuid('subscription_id')->constrained('subscriptions')->restrictOnDelete();
            $table->string('kind', 40);
            $table->dateTime('applied_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_payment_applications');
    }
};

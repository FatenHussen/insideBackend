<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-LST-06 AC-3: what the call to an owner established. `available`,
 * `sold` and `rented` act on the listing as the owner's own answer would;
 * `no_answer` only closes the task. Null for tasks closed with a note only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('listing_contact_tasks', function (Blueprint $table): void {
            $table->string('outcome', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('listing_contact_tasks', function (Blueprint $table): void {
            $table->dropColumn('outcome');
        });
    }
};

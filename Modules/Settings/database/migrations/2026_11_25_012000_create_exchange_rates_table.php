<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('base_currency', 3);
            $table->char('quote_currency', 3);
            $table->decimal('rate', 20, 10);
            $table->dateTime('effective_at');
            $table->foreignUuid('created_by')->constrained('staff_users')->restrictOnDelete();
            $table->text('reason');
            $table->timestamps();
            $table->unique(['base_currency', 'quote_currency', 'effective_at'], 'exchange_rates_pair_effective_uq');
            $table->index(['base_currency', 'quote_currency', 'effective_at'], 'exchange_rates_lookup_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};

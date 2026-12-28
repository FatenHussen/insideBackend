<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FR-ADM-01 AC-4: the reported and duplicate queues lock an item while a
 * reviewer has it open, like the listing review queue. A claim lives for a
 * limited time; a closed item keeps no claim.
 */
return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['moderation_listing_reports', 'moderation_duplicate_candidates'];

    public function up(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->foreignUuid('claimed_by')->nullable()->constrained('staff_users')->nullOnDelete();
                $table->dateTime('claim_expires_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('claimed_by');
                $table->dropColumn('claim_expires_at');
            });
        }
    }
};

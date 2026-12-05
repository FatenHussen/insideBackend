<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * M16 Analytics business-event log (FR-ADM-10).
 *
 * One row per business fact. The unique deduplication key makes capture
 * idempotent: replaying a job or retrying a request cannot inflate a metric.
 * Dimensions are non-personal (ids of catalog entries, channels, staff ids);
 * no phone number, name or free text is stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('analytics_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('event_type', 80);
            $table->char('dedupe_hash', 64)->unique('analytics_events_dedupe_uq');
            $table->uuid('subject_id')->nullable();
            $table->json('dimensions');
            $table->dateTime('occurred_at');
            $table->dateTime('recorded_at');
            $table->index(['event_type', 'occurred_at'], 'analytics_events_type_time_idx');
            $table->index(['subject_id', 'event_type'], 'analytics_events_subject_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('analytics_events');
    }
};

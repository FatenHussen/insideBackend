<?php

namespace App\Shared\Contracts;

use Carbon\CarbonImmutable;

/**
 * Durable business-event capture for M16 Analytics (FR-ADM-10).
 *
 * Owning modules emit an event from their first implemented action. The
 * deduplication key identifies the business fact, so replaying a job or
 * retrying a request never counts the same fact twice.
 */
interface AnalyticsRecorder
{
    /**
     * @param  string  $eventType  Stable dotted identifier, for example `request.accepted`.
     * @param  string  $dedupeKey  Unique identity of the business fact.
     * @param  array<string, scalar|null>  $dimensions  Non-personal attributes used for filtering.
     */
    public function record(string $eventType, string $dedupeKey, array $dimensions = [], ?string $subjectId = null, ?CarbonImmutable $occurredAt = null): void;
}
